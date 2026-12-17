<?php

use App\Actions\Cycles\CompleteCycle;
use App\Actions\Cycles\PlanCycle;
use App\Actions\Cycles\StartCycle;
use App\Actions\Invitations\InvitePerson;
use App\Actions\Teams\HandOffWork;
use App\Enums\CycleStartResult;
use App\Enums\Role;
use App\Models\Invitation;
use App\Models\Team;
use App\Models\Cycle;
use App\Support\RichText;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Team · Orbitasks')] class extends Component
{
    #[Locked]
    public int $teamId;

    public string $name = '';

    public string $description = '';

    public string $cycleName = '';

    public string $cycleGoal = '';

    public string $cycleStartDate = '';

    public string $cycleEndDate = '';

    public array $cycleGoals = [];

    public array $rolloverTargets = [];

    public string $memberEmail = '';

    public string $memberRole = 'member';

    public ?string $statusMessage = null;

    public string $statusType = 'success';

    public string $awayUntil = '';

    public string $awayBackupId = '';

    public function mount(int $team): void
    {
        $record = auth()->user()->teams()->findOrFail($team);
        $this->authorize('view', $record);
        $this->teamId = $record->id;
        $this->name = $record->name;
        $this->description = $record->description ?? '';
        $this->statusMessage = session('status');
        $this->cycleGoals = $record->cycles()->where('status', 'planned')->pluck('goal', 'id')->map(fn ($goal) => $goal ?? '')->all();
    }

    #[Computed]
    public function team(): Team
    {
        return auth()->user()->teams()->with(['owner', 'members' => fn ($query) => $query->orderBy('name')])->findOrFail($this->teamId);
    }

    #[Computed]
    public function teamOverview(): array
    {
        $openTasks = Task::query()
            ->whereHas('project', fn ($query) => $query->where('team_id', $this->team->id))
            ->whereHas('status', fn ($query) => $query->where('is_complete', false));

        return [
            'projects' => $this->team->projects()->count(),
            'open_tasks' => (clone $openTasks)->count(),
            'overdue_tasks' => (clone $openTasks)->whereDate('due_date', '<', today())->count(),
            'unassigned_tasks' => (clone $openTasks)->whereNull('assignee_id')->count(),
        ];
    }

    #[Computed]
    public function membersWithWorkload()
    {
        return $this->team->members()
            ->withCount([
                'assignedTasks as team_open_tasks_count' => fn ($query) => $query
                    ->whereHas('project', fn ($project) => $project->where('team_id', $this->team->id))
                    ->whereHas('status', fn ($status) => $status->where('is_complete', false)),
                'assignedTasks as team_overdue_tasks_count' => fn ($query) => $query
                    ->whereHas('project', fn ($project) => $project->where('team_id', $this->team->id))
                    ->whereHas('status', fn ($status) => $status->where('is_complete', false))
                    ->whereDate('due_date', '<', today()),
            ])
            ->with('awayBackup:id,name')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array<int, array{open_tasks: int, week_points: int, busy: bool}>
     */
    #[Computed]
    public function memberCapacity(): array
    {
        return \App\Support\TeamPulse::workloadFor($this->team->members->pluck('id')->all());
    }

    /**
     * Each member's check-in for this team's projects, written from their tasks.
     *
     * @return array<int, array{user: User, done: \Illuminate\Database\Eloquent\Collection<int, Task>, doing: \Illuminate\Database\Eloquent\Collection<int, Task>, blocked: \Illuminate\Database\Eloquent\Collection<int, Task>}>
     */
    #[Computed]
    public function checkIns(): array
    {
        $projectIds = $this->team->projects()->pluck('id')->all();

        return $this->team->members()->orderBy('name')->get()
            ->map(fn (User $member): array => ['user' => $member, ...\App\Support\CheckIn::for($member, $projectIds)])
            ->all();
    }

    #[Computed]
    public function quietCredit()
    {
        return \App\Support\TeamPulse::quietCredit($this->team);
    }

    #[Computed]
    public function projects()
    {
        return $this->team->projects()->with('user')->withCount('tasks')->latest('updated_at')->get();
    }

    #[Computed]
    public function cycles()
    {
        return $this->team->cycles()
            ->withCount([
                'tasks',
                'tasks as completed_tasks_count' => fn ($query) => $query->whereHas('status', fn ($status) => $status->where('is_complete', true)),
                'tasks as open_tasks_count' => fn ($query) => $query->whereHas('status', fn ($status) => $status->where('is_complete', false)),
            ])
            ->withSum('tasks', 'story_points')
            ->withSum(['tasks as completed_story_points' => fn ($query) => $query->whereHas('status', fn ($status) => $status->where('is_complete', true))], 'story_points')
            ->with(['snapshots' => fn ($query) => $query->orderBy('snapshot_date')->orderBy('created_at')])
            ->get();
    }

    /**
     * @return array{count: int, average: float}
     */
    #[Computed]
    public function cycleVelocity(): array
    {
        $deliveredPoints = $this->cycles
            ->where('status', 'completed')
            ->map(fn (Cycle $cycle) => $cycle->snapshots->firstWhere('snapshot_type', 'completion')?->completed_story_points)
            ->filter(fn (?int $points): bool => $points !== null);

        return [
            'count' => $deliveredPoints->count(),
            'average' => $deliveredPoints->isEmpty() ? 0 : round($deliveredPoints->avg(), 1),
        ];
    }

    public function createCycle(PlanCycle $planCycle): void
    {
        $team = $this->team;
        $this->authorize('update', $team);

        $this->cycleName = trim($this->cycleName);
        $validated = $this->validate([
            'cycleName' => ['required', 'string', 'max:120', Rule::unique('cycles', 'name')->where('team_id', $team->id)],
            'cycleGoal' => ['nullable', 'string', 'max:500'],
            'cycleStartDate' => ['required', 'date'],
            'cycleEndDate' => ['required', 'date', 'after_or_equal:cycleStartDate'],
        ]);

        $cycle = $planCycle->handle($team, $validated['cycleName'], $validated['cycleGoal'] ?? null, $validated['cycleStartDate'], $validated['cycleEndDate']);

        if ($cycle === null) {
            $this->addError('cycleStartDate', 'Cycle dates cannot overlap another cycle for this team.');

            return;
        }

        $this->cycleGoals[$cycle->id] = $cycle->goal ?? '';

        $this->reset('cycleName', 'cycleGoal', 'cycleStartDate', 'cycleEndDate');
        $this->statusMessage = 'Sprint planned.';
        $this->statusType = 'success';
        unset($this->cycles, $this->cycleVelocity);
    }

    public function saveCycleGoal(int $cycleId): void
    {
        $team = $this->team;
        $this->authorize('update', $team);
        $cycle = $team->cycles()->where('status', 'planned')->findOrFail($cycleId);
        $key = 'cycleGoals.'.$cycleId;
        $validated = $this->validate([$key => ['required', 'string', 'max:500']]);
        $cycle->update(['goal' => trim($validated['cycleGoals'][$cycleId])]);

        $this->statusMessage = 'Sprint goal saved.';
        $this->statusType = 'success';
        unset($this->cycles, $this->cycleVelocity);
    }

    public function startCycle(StartCycle $startCycle, int $cycleId): void
    {
        $team = $this->team;
        $this->authorize('update', $team);
        $cycle = $team->cycles()->findOrFail($cycleId);
        abort_unless($cycle->status === 'planned', 422);

        $goal = trim((string) ($this->cycleGoals[$cycleId] ?? $cycle->goal));
        if ($goal === '') {
            $this->addError('cycleGoals.'.$cycleId, 'Add a sprint goal before starting this sprint.');

            return;
        }

        $this->cycleGoals[$cycleId] = $goal;
        $this->validate(['cycleGoals.'.$cycleId => ['required', 'string', 'max:500']]);

        $result = $startCycle->handle($team, $cycle, $goal);

        $this->statusMessage = match ($result) {
            CycleStartResult::Started => $cycle->name.' started.',
            CycleStartResult::AlreadyEnded => 'This sprint has already passed. Update its dates before starting it.',
            CycleStartResult::AnotherCycleActive => 'Complete the active sprint before starting another one.',
        };
        $this->statusType = $result === CycleStartResult::Started ? 'success' : 'error';
        unset($this->cycles, $this->cycleVelocity);
    }

    public function completeCycle(CompleteCycle $completeCycle, int $cycleId): void
    {
        $team = $this->team;
        $this->authorize('update', $team);
        $cycle = $team->cycles()->findOrFail($cycleId);
        abort_unless($cycle->status === 'active', 422);

        $target = (string) ($this->rolloverTargets[$cycleId] ?? 'backlog');
        $allowedTargets = ['backlog', ...array_map('strval', $completeCycle->rolloverCycleIds($team, $cycle))];

        if (! in_array($target, $allowedTargets, true)) {
            $this->addError('rolloverTargets.'.$cycleId, 'Choose the backlog or an upcoming sprint from this team.');

            return;
        }

        $openTaskCount = $completeCycle->handle($cycle, $target === 'backlog' ? null : (int) $target);

        $this->statusMessage = $openTaskCount === 0
            ? $cycle->name.' completed.'
            : $cycle->name.' completed. '.$openTaskCount.' open '.Str::plural('task', $openTaskCount).' moved to '.($target === 'backlog' ? 'the backlog' : 'the selected sprint').'.';
        $this->statusType = 'success';
        unset($this->cycles, $this->cycleVelocity, $this->teamOverview, $this->membersWithWorkload);
    }

    public function saveTeam(): void
    {
        $team = $this->team;
        $this->authorize('update', $team);
        $this->description = RichText::sanitize($this->description);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:10000'],
        ]);

        if (mb_strlen(RichText::plainText($validated['description'] ?? '')) > 2000) {
            $this->addError('description', 'The description may not be greater than 2000 characters.');

            return;
        }

        $team->update($validated);
        $this->statusMessage = 'Team details updated.';
        unset($this->team);
    }

    public function addMember(InvitePerson $invitePerson): void
    {
        $team = $this->team;
        $this->authorize('update', $team);

        $validated = $this->validate([
            'memberEmail' => ['required', 'email', 'max:255'],
            'memberRole' => ['required', Rule::in(Role::assignableValues())],
        ]);

        if ($validated['memberRole'] === Role::Admin->value && auth()->id() !== $team->owner_id) {
            $this->addError('memberRole', 'Only the team owner can add another team admin.');

            return;
        }

        $member = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($validated['memberEmail'])])->first();

        if ($member === null) {
            $invitePerson->handle($team, $validated['memberEmail'], Role::from($validated['memberRole']), auth()->user());
            $this->reset('memberEmail');
            $this->memberRole = 'member';
            $this->statusMessage = 'Invitation sent to '.$validated['memberEmail'].'. They’ll join the team after they create an account.';
            unset($this->pendingInvitations);

            return;
        }

        if ($team->members()->whereKey($member->id)->exists()) {
            $this->addError('memberEmail', 'This person is already in the team.');

            return;
        }

        $team->members()->attach($member->id, ['role' => $validated['memberRole']]);
        $this->reset('memberEmail');
        $this->memberRole = 'member';
        $this->statusMessage = $member->name.' was added to the team.';
        unset($this->team);
    }

    public function updateMemberRole(int $memberId, string $role): void
    {
        $team = $this->team;
        $this->authorize('update', $team);

        if (! in_array($role, Role::assignableValues(), true) || $memberId === $team->owner_id) {
            return;
        }

        if ($role === 'admin' && auth()->id() !== $team->owner_id) {
            $this->feedback('Only the team owner can promote a new admin.', 'error');

            return;
        }

        $targetMember = $team->members()->whereKey($memberId)->firstOrFail();
        if ($targetMember->pivot->role === 'admin' && auth()->id() !== $team->owner_id) {
            $this->feedback('Only the team owner can change an admin’s role.', 'error');

            return;
        }

        $team->members()->updateExistingPivot($memberId, ['role' => $role]);
        $this->feedback('Team role updated.');
        unset($this->team);
    }

    #[Computed]
    public function pendingInvitations()
    {
        return Invitation::query()->pending()->where('team_id', $this->teamId)->latest()->get();
    }

    public function revokeInvitation(int $invitationId): void
    {
        $team = $this->team;
        $this->authorize('update', $team);

        Invitation::query()->pending()->where('team_id', $team->id)->whereKey($invitationId)->delete();
        $this->feedback('Invitation revoked.');
        unset($this->pendingInvitations);
    }

    public function removeMember(int $memberId): void
    {
        $team = $this->team;
        $this->authorize('update', $team);

        if ($memberId === $team->owner_id) {
            $this->feedback('The team owner cannot be removed.', 'error');

            return;
        }

        $member = $team->members()->whereKey($memberId)->firstOrFail();
        if ($member->pivot->role === 'admin' && auth()->id() !== $team->owner_id) {
            $this->feedback('Only the team owner can remove a team admin.', 'error');

            return;
        }
        $team->members()->detach($memberId);
        $this->feedback($member->name.' was removed from the team. They may still have direct access to individual projects.');
        unset($this->team);
    }

    public function deleteTeam(): void
    {
        $team = $this->team;
        $this->authorize('delete', $team);

        DB::transaction(fn () => $team->delete());

        session()->flash('status', 'Team deleted. Its projects remain available to their owners.');
        $this->redirectRoute('teams.index');
    }

    /**
     * Hands the signed-in member's open team tasks to a backup while they are away.
     */
    public function handOff(HandOffWork $handOffWork): void
    {
        $team = $this->team;
        $memberIds = array_map('intval', $team->members()->pluck('users.id')->all());
        abort_unless(in_array(auth()->id(), $memberIds, true), 403);

        $validated = $this->validate([
            'awayUntil' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(90)->toDateString()],
            'awayBackupId' => ['required', 'integer', Rule::in(array_values(array_diff($memberIds, [auth()->id()])))],
        ], [
            'awayUntil.before_or_equal' => 'Pick a return date within the next 90 days.',
            'awayBackupId.in' => 'Pick a teammate on this team.',
        ], ['awayUntil' => 'return date', 'awayBackupId' => 'backup']);

        $backup = User::query()->findOrFail((int) $validated['awayBackupId']);
        $handed = $handOffWork->handle($team, auth()->user(), $backup, \Carbon\CarbonImmutable::parse($validated['awayUntil']));

        $this->reset('awayUntil', 'awayBackupId');
        unset($this->membersWithWorkload, $this->memberCapacity, $this->checkIns);
        $this->feedback($handed === 0
            ? 'You are marked away. You had no open tasks here to hand over.'
            : 'You are marked away. '.$handed.' open '.Str::plural('task', $handed).' moved to '.$backup->name.'.');
    }

    public function comeBack(HandOffWork $handOffWork): void
    {
        $handOffWork->endAway(auth()->user());
        unset($this->membersWithWorkload);
        $this->feedback('Welcome back. Tasks your backup picked up stay with them until you move them back.');
    }

    private function feedback(string $message, string $type = 'success'): void
    {
        $this->statusMessage = $message;
        $this->statusType = $type;
    }
};
?>

<main class="mx-auto w-full max-w-7xl flex-1 px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
    <a href="{{ route('teams.index') }}" wire:navigate class="inline-flex items-center gap-2 text-sm font-medium text-indigo-600 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600"><span aria-hidden="true">←</span> All teams</a>

    @if ($statusMessage)
        <p @if ($statusType === 'error') role="alert" @else role="status" @endif @class(['mt-5 rounded-lg border px-4 py-3 text-sm font-medium', 'border-emerald-200 bg-emerald-50 text-emerald-800' => $statusType === 'success', 'border-red-200 bg-red-50 text-red-800' => $statusType === 'error'])>{{ $statusMessage }}</p>
    @endif

    <div class="mt-5 grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(18rem,.65fr)]">
        <div>
            <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-indigo-600">Team workspace</p>
                        <h1 class="mt-2 break-words text-4xl font-extrabold tracking-tight text-slate-900">{{ $this->team->name }}</h1>
                        <div class="rich-text-output mt-2 text-sm leading-6 text-slate-500">{!! \App\Support\RichText::sanitize($this->team->description) ?: 'Projects shared with this team are visible to every team member.' !!}</div>
                    </div>
                    @can('delete', $this->team)
                        <button type="button" wire:click="deleteTeam" wire:confirm="Delete this team? Its projects will be kept and become personal projects." wire:loading.attr="disabled" class="shrink-0 rounded-lg px-3 py-2 text-sm font-semibold text-red-600 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 disabled:opacity-50">Delete team</button>
                    @endcan
                </div>
                <p class="mt-4 text-xs text-slate-500">Owned by {{ $this->team->owner->name }} · {{ $this->team->members->count() }} {{ \Illuminate\Support\Str::plural('member', $this->team->members->count()) }}</p>
            </section>

            <section class="mt-6" aria-label="Team workload overview">
                <h2 class="sr-only">Team workload overview</h2>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-3xl border border-slate-200 bg-white p-4 shadow-soft"><p class="text-xs font-medium text-slate-500">Projects</p><p class="mt-1 text-2xl font-bold text-slate-900">{{ $this->teamOverview['projects'] }}</p></div>
                    <div class="rounded-3xl border border-slate-200 bg-white p-4 shadow-soft"><p class="text-xs font-medium text-slate-500">Open tasks</p><p class="mt-1 text-2xl font-bold text-slate-900">{{ $this->teamOverview['open_tasks'] }}</p></div>
                    <div class="rounded-3xl border border-slate-200 bg-white p-4 shadow-soft"><p class="text-xs font-medium text-slate-500">Overdue</p><p class="mt-1 text-2xl font-bold text-amber-600">{{ $this->teamOverview['overdue_tasks'] }}</p></div>
                    <div class="rounded-3xl border border-slate-200 bg-white p-4 shadow-soft"><p class="text-xs font-medium text-slate-500">Unassigned open tasks</p><p class="mt-1 text-2xl font-bold text-slate-900">{{ $this->teamOverview['unassigned_tasks'] }}</p></div>
                </div>
            </section>

            <section class="mt-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft" aria-labelledby="team-cycles-heading">
                <div class="flex items-start justify-between gap-4">
                    <div><h2 id="team-cycles-heading" class="text-lg font-semibold text-slate-900">Team sprints</h2><p class="mt-1 text-sm text-slate-500">Set a sprint goal, plan team work, and review delivery.</p></div>
                    <div class="shrink-0 rounded-lg bg-indigo-50 px-3 py-2 text-right text-sm">
                        <span class="font-semibold text-indigo-700">{{ $this->cycleVelocity['average'] }}</span>
                        <span class="text-indigo-700"> avg delivered points</span>
                        <span class="block text-xs text-indigo-600">{{ $this->cycleVelocity['count'] }} completed sprints</span>
                    </div>
                </div>

                @can('update', $this->team)
                    <form wire:submit="createCycle" class="mt-5 grid gap-3 rounded-lg bg-slate-50 p-4 sm:grid-cols-2 lg:grid-cols-5">
                        <div><label for="cycle-name" class="block text-xs font-medium text-slate-700">Sprint name</label><input id="cycle-name" wire:model="cycleName" maxlength="120" required placeholder="Sprint 1" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">@error('cycleName')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                        <div><label for="cycle-goal" class="block text-xs font-medium text-slate-700">Sprint goal <span class="font-normal text-slate-500">(required to start)</span></label><input id="cycle-goal" wire:model="cycleGoal" maxlength="500" placeholder="What outcome will this sprint deliver?" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">@error('cycleGoal')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                        <div><label for="cycle-start" class="block text-xs font-medium text-slate-700">Starts</label><input id="cycle-start" type="date" wire:model="cycleStartDate" required class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">@error('cycleStartDate')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                        <div><label for="cycle-end" class="block text-xs font-medium text-slate-700">Ends</label><input id="cycle-end" type="date" wire:model="cycleEndDate" required class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">@error('cycleEndDate')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                        <div class="flex items-end"><button type="submit" wire:loading.attr="disabled" wire:target="createCycle" class="min-h-10 w-full rounded-full bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-60"><span wire:loading.remove wire:target="createCycle">Plan sprint</span><span wire:loading wire:target="createCycle">Planning...</span></button></div>
                    </form>
                @endcan

                @if ($this->cycles->isNotEmpty())
                    <ul class="mt-5 divide-y divide-slate-100">
                        @foreach ($this->cycles as $cycle)
                            <li wire:key="team-cycle-{{ $cycle->id }}" class="space-y-3 py-4">
                                @php($completion = $cycle->tasks_count > 0 ? (int) round($cycle->completed_tasks_count / $cycle->tasks_count * 100) : 0)
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2"><p class="text-sm font-semibold text-slate-900">{{ $cycle->name }}</p><span @class(['rounded-full px-2.5 py-1 text-xs font-semibold capitalize', 'bg-emerald-50 text-emerald-700' => $cycle->status === 'active', 'bg-indigo-50 text-indigo-700' => $cycle->status === 'planned', 'bg-slate-100 text-slate-600' => $cycle->status === 'completed'])>{{ $cycle->status === 'planned' ? ($cycle->start_date->isFuture() ? 'upcoming' : 'planned') : ($cycle->status === 'active' ? 'active' : 'completed') }}</span></div>
                                        <p class="mt-1 text-xs text-slate-500">{{ $cycle->start_date->format('M j, Y') }} – {{ $cycle->end_date->format('M j, Y') }} · {{ $cycle->tasks_count }} {{ \Illuminate\Support\Str::plural('task', $cycle->tasks_count) }} · {{ $cycle->completed_tasks_count }} complete · {{ $cycle->open_tasks_count }} open</p>
                                        @if ($cycle->goal)<p class="mt-2 text-sm text-slate-700"><span class="font-medium">Goal:</span> {{ $cycle->goal }}</p>@elseif ($cycle->status === 'planned')<p class="mt-2 text-xs text-amber-700">Set a sprint goal before starting.</p>@endif
                                        <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-label="{{ $cycle->name }} task completion" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $completion }}"><div class="h-full rounded-full bg-emerald-500 transition-all" style="width: {{ $completion }}%"></div></div>
                                        <p class="mt-1 text-xs text-slate-500">{{ $completion }}% complete · {{ $cycle->tasks_sum_story_points ?? 0 }} planned points · {{ $cycle->completed_story_points ?? 0 }} completed points</p>
                                        @if ($cycle->status === 'completed' && $cycle->snapshots->isNotEmpty())
                                            @php($finalSnapshot = $cycle->snapshots->last())
                                            <details class="mt-4 rounded-lg border border-slate-200">
                                                <summary class="cursor-pointer px-3 py-2 text-sm font-semibold text-slate-700">Sprint report · {{ $finalSnapshot->completed_story_points }} points delivered</summary>
                                                <div class="overflow-x-auto border-t border-slate-200">
                                                    <table class="w-full min-w-[38rem] text-left text-xs">
                                                        <thead class="bg-slate-50 text-slate-500"><tr><th class="px-3 py-2 font-medium">Date</th><th class="px-3 py-2 font-medium">Scope (points)</th><th class="px-3 py-2 font-medium">Completed (points)</th><th class="px-3 py-2 font-medium">Remaining</th><th class="px-3 py-2 font-medium">Tasks complete</th></tr></thead>
                                                        <tbody class="divide-y divide-slate-100">
                                                            @php($previousSnapshot = null)
                                                            @foreach ($cycle->snapshots as $snapshot)
                                                                @php($scopeChange = $previousSnapshot ? $snapshot->total_story_points - $previousSnapshot->total_story_points : null)
                                                                <tr>
                                                                    <td class="whitespace-nowrap px-3 py-2 text-slate-700">{{ $snapshot->snapshot_date->format('M j') }} <span class="text-slate-500">{{ $snapshot->snapshot_type === 'start' ? '· start' : ($snapshot->snapshot_type === 'completion' ? '· final' : '') }}</span></td>
                                                                    <td class="px-3 py-2 text-slate-700">{{ $snapshot->total_story_points }} @if ($scopeChange !== null && $scopeChange !== 0)<span class="{{ $scopeChange > 0 ? 'text-amber-600' : 'text-emerald-600' }}">({{ $scopeChange > 0 ? '+' : '' }}{{ $scopeChange }})</span>@endif</td>
                                                                    <td class="px-3 py-2 text-slate-700">{{ $snapshot->completed_story_points }}</td>
                                                                    <td class="px-3 py-2 text-slate-700">{{ max(0, $snapshot->total_story_points - $snapshot->completed_story_points) }}</td>
                                                                    <td class="px-3 py-2 text-slate-700">{{ $snapshot->completed_tasks }} / {{ $snapshot->total_tasks }}</td>
                                                                </tr>
                                                                @php($previousSnapshot = $snapshot)
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </details>
                                        @elseif ($cycle->status === 'completed')
                                            <p class="mt-3 text-xs text-slate-500">Historical reporting starts when a sprint is tracked; no daily snapshots are available for this sprint.</p>
                                        @endif
                                    </div>
                                    @can('update', $this->team)
                                        <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                                            @if ($cycle->status === 'planned')
                                                <input type="text" wire:model="cycleGoals.{{ $cycle->id }}" maxlength="500" aria-label="Sprint goal for {{ $cycle->name }}" placeholder="Add sprint goal" class="min-h-9 min-w-48 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                                                <button type="button" wire:click="saveCycleGoal({{ $cycle->id }})" class="rounded-full border border-slate-300 px-2.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Save goal</button>
                                                <button type="button" wire:click="startCycle({{ $cycle->id }})" wire:loading.attr="disabled" class="rounded-full bg-indigo-600 px-3 py-2 text-xs font-semibold text-white hover:bg-indigo-700 disabled:opacity-50">Start sprint</button>
                                                @error('cycleGoals.'.$cycle->id)<p class="w-full text-xs text-red-600">{{ $message }}</p>@enderror
                                            @elseif ($cycle->status === 'active')
                                                <select wire:model="rolloverTargets.{{ $cycle->id }}" aria-label="Move unfinished tasks to" class="min-h-9 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"><option value="backlog">Move unfinished to backlog</option>@foreach ($this->cycles as $targetCycle)@if ($targetCycle->status === 'planned' && $targetCycle->end_date->gte(today()))<option value="{{ $targetCycle->id }}">Move unfinished to {{ $targetCycle->name }}</option>@endif @endforeach</select>
                                                <button type="button" wire:click="completeCycle({{ $cycle->id }})" wire:confirm="Complete {{ $cycle->name }} and move its unfinished tasks to the selected destination?" wire:loading.attr="disabled" class="rounded-full bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">Complete sprint</button>
                                                @error('rolloverTargets.'.$cycle->id)<p class="w-full text-xs text-red-600">{{ $message }}</p>@enderror
                                            @endif
                                        </div>
                                    @endcan
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-5 rounded-2xl border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500">No cycles yet. Create one to start planning work in time-boxed iterations.</p>
                @endif

                @if ($this->cycleVelocity['count'] > 0)
                    <div class="mt-5 border-t border-slate-200 pt-4">
                        <h3 class="text-sm font-semibold text-slate-900">Historical velocity</h3>
                        <ul class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($this->cycles->where('status', 'completed')->sortByDesc('completed_at')->take(6) as $completedCycle)
                                @php($completionSnapshot = $completedCycle->snapshots->firstWhere('snapshot_type', 'completion'))
                                @if ($completionSnapshot)
                                    <li wire:key="team-velocity-{{ $completedCycle->id }}" class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2 text-sm">
                                        <span class="truncate text-slate-700">{{ $completedCycle->name }}</span>
                                        <span class="shrink-0 font-semibold tabular-nums text-slate-900">{{ $completionSnapshot->completed_story_points }} pts</span>
                                    </li>
                                @endif
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>

            <section class="mt-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft">
                <div class="flex items-start justify-between gap-4">
                    <div><h2 class="text-lg font-semibold text-slate-900">Team projects</h2><p class="mt-1 text-sm text-slate-500">Team members can see every project in this list.</p></div>
                    <a href="{{ route('projects.create') }}?team={{ $this->team->id }}" wire:navigate class="shrink-0 rounded-full bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700">New project</a>
                </div>
                @if ($this->projects->isNotEmpty())
                    <ul class="mt-5 divide-y divide-slate-100">
                        @foreach ($this->projects as $project)
                            <li wire:key="team-project-{{ $project->id }}" class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0"><a href="{{ route('projects.show', $project) }}" wire:navigate class="block truncate text-sm font-semibold text-slate-900 hover:text-indigo-600 focus:outline-none focus-visible:underline">{{ $project->name }}</a><p class="mt-1 text-xs text-slate-500">Created by {{ $project->user->name }} · {{ $project->tasks_count }} {{ \Illuminate\Support\Str::plural('task', $project->tasks_count) }}</p></div>
                                <a href="{{ route('projects.board', $project) }}" wire:navigate class="text-sm font-medium text-indigo-600 hover:underline">Open board</a>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="mt-5 rounded-2xl border border-dashed border-slate-300 px-5 py-8 text-center"><p class="text-sm text-slate-500">No team projects yet.</p><a href="{{ route('projects.create') }}?team={{ $this->team->id }}" wire:navigate class="mt-3 inline-flex rounded-lg px-3 py-2 text-sm font-semibold text-indigo-600 hover:bg-indigo-50">Create the first project</a></div>
                @endif
            </section>

            <section class="mt-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft" aria-labelledby="team-check-ins-heading">
                <h2 id="team-check-ins-heading" class="text-lg font-semibold text-slate-900">Daily check-ins</h2>
                <p class="mt-1 text-sm text-slate-500">Written from everyone's tasks since yesterday, so nobody has to type a stand-up.</p>
                <ul class="mt-4 space-y-3">
                    @foreach ($this->checkIns as $checkIn)
                        <li wire:key="check-in-{{ $checkIn['user']->id }}" class="rounded-2xl bg-slate-50 px-4 py-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-semibold text-slate-900">{{ $checkIn['user']->name }}</span>
                                @if ($checkIn['user']->isFocusing())
                                    <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-700">Focusing · back in {{ (int) ceil(now()->diffInMinutes($checkIn['user']->focus_until)) }} min</span>
                                @endif
                            </div>
                            @if ($checkIn['done']->isEmpty() && $checkIn['doing']->isEmpty() && $checkIn['blocked']->isEmpty())
                                <p class="mt-1 text-sm text-slate-500">No task activity since yesterday.</p>
                            @else
                                <dl class="mt-2 grid gap-2 text-sm sm:grid-cols-3">
                                    @foreach (['done' => 'Done', 'doing' => 'Working on', 'blocked' => 'Blocked'] as $key => $heading)
                                        <div class="min-w-0">
                                            <dt @class(['text-xs font-semibold', 'text-emerald-700' => $key === 'done', 'text-indigo-600' => $key === 'doing', 'text-red-600' => $key === 'blocked'])>{{ $heading }}</dt>
                                            @forelse ($checkIn[$key] as $task)
                                                <dd class="truncate text-slate-700"><a href="{{ route('projects.tasks.edit', ['project' => $task->project_id, 'task' => $task->id]) }}" wire:navigate class="hover:text-indigo-700 focus:outline-none focus-visible:underline"><span class="font-mono text-[11px] text-slate-500">{{ $task->issueKey($task->project) }}</span> {{ $task->title }}</a></dd>
                                            @empty
                                                <dd class="text-slate-400">Nothing</dd>
                                            @endforelse
                                        </div>
                                    @endforeach
                                </dl>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>

        <aside class="space-y-6">
            @can('update', $this->team)
                <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-soft">
                    <h2 class="text-base font-semibold text-slate-900">Team details</h2>
                    <form wire:submit="saveTeam" class="mt-4 space-y-3">
                        <div><label for="team-name" class="block text-sm font-medium text-slate-800">Name</label><input id="team-name" wire:model="name" required maxlength="120" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">@error('name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
                        <div><label class="mb-1.5 block text-sm font-medium text-slate-800">Description</label><x-rich-text-editor model="description" :value="$description" id="team-description" label="Team description" placeholder="Add a description for this team..." min-height="7rem" />@error('description')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
                        <button type="submit" wire:loading.attr="disabled" wire:target="saveTeam" class="rounded-full border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50">Save details</button>
                    </form>
                </section>

                <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-soft">
                    <h2 class="text-base font-semibold text-slate-900">Add or invite a member</h2>
                    <p class="mt-1 text-xs leading-5 text-slate-500">People with an Orbitasks account join right away. Anyone else gets an email invitation. Members see all projects assigned to this team.</p>
                    <form wire:submit="addMember" class="mt-4 space-y-3">
                        <div><label for="member-email" class="block text-sm font-medium text-slate-800">Email</label><input id="member-email" type="email" wire:model="memberEmail" required placeholder="person@example.com" @error('memberEmail') aria-invalid="true" aria-describedby="member-email-error" @enderror class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">@error('memberEmail')<p id="member-email-error" class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
                        <div><label for="member-role" class="block text-sm font-medium text-slate-800">Role</label><select id="member-role" wire:model="memberRole" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm"><option value="member">Member</option><option value="viewer">Viewer (read and comment only)</option>@if (auth()->id() === $this->team->owner_id)<option value="admin">Admin</option>@endif</select>@error('memberRole')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
                        <button type="submit" wire:loading.attr="disabled" wire:target="addMember" class="inline-flex min-h-10 w-full items-center justify-center rounded-full bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"><span wire:loading.remove wire:target="addMember">Add or invite</span><span wire:loading wire:target="addMember">Adding...</span></button>
                    </form>
                </section>
            @endcan

            @php($me = auth()->user())
            <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-soft" aria-labelledby="handoff-heading">
                <h2 id="handoff-heading" class="text-base font-semibold text-slate-900">Going away?</h2>
                @if ($me->isAway())
                    <p class="mt-1 text-sm text-slate-600">You're away until {{ $me->away_until->format('M j') }}{{ $me->awayBackup ? ', and '.$me->awayBackup->name.' is covering' : '' }}.</p>
                    <button type="button" wire:click="comeBack" class="mt-3 rounded-full bg-slate-100 px-3 py-1.5 text-sm font-semibold text-slate-700 hover:bg-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">I'm back</button>
                @elseif ($this->team->members->count() > 1)
                    <p class="mt-1 text-xs text-slate-500">Hand your open tasks here to a teammate, so nothing waits on you while you're out.</p>
                    <form wire:submit="handOff" class="mt-3 space-y-2">
                        <div>
                            <label for="away-until" class="block text-xs font-medium text-slate-700">Back on</label>
                            <input id="away-until" type="date" wire:model="awayUntil" min="{{ today()->toDateString() }}" class="mt-1 block w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                            @error('awayUntil') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="away-backup" class="block text-xs font-medium text-slate-700">Backup</label>
                            <select id="away-backup" wire:model="awayBackupId" class="mt-1 block w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-soft outline-none focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                                <option value="">Choose a teammate</option>
                                @foreach ($this->team->members->where('id', '!=', $me->id)->sortBy('name') as $teammate)
                                    <option value="{{ $teammate->id }}">{{ $teammate->name }}</option>
                                @endforeach
                            </select>
                            @error('awayBackupId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <button type="submit" wire:loading.attr="disabled" wire:target="handOff" class="w-full rounded-full bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-60">Hand off my work</button>
                    </form>
                @else
                    <p class="mt-1 text-xs text-slate-500">Invite a teammate to hand your work to them while you're out.</p>
                @endif
            </section>

            <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-soft" aria-labelledby="quiet-credit-heading">
                <h2 id="quiet-credit-heading" class="text-base font-semibold text-slate-900">Quiet credit</h2>
                <p class="mt-1 text-xs text-slate-500">Reviews, helpful comments and unblocked teammates in the last 7 days: the work boards don't show.</p>
                <ul class="mt-3 space-y-2">
                    @forelse ($this->quietCredit as $row)
                        <li wire:key="quiet-credit-{{ $row['user']->id }}" class="flex items-center justify-between gap-3 rounded-2xl bg-slate-50 px-3 py-2">
                            <span class="min-w-0 truncate text-sm font-medium text-slate-900">{{ $row['user']->name }}</span>
                            <span class="shrink-0 text-xs text-slate-600">{{ $row['reviews'] }} {{ \Illuminate\Support\Str::plural('review', $row['reviews']) }} · {{ $row['helpful_comments'] }} {{ \Illuminate\Support\Str::plural('comment', $row['helpful_comments']) }} · {{ $row['unblocks'] }} {{ \Illuminate\Support\Str::plural('unblock', $row['unblocks']) }}</span>
                        </li>
                    @empty
                        <li class="text-sm text-slate-500">No reviews or help recorded this week yet.</li>
                    @endforelse
                </ul>
            </section>

            <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-soft">
                <h2 class="text-base font-semibold text-slate-900">Members</h2>
                <ul class="mt-3 divide-y divide-slate-100">
                    @foreach ($this->membersWithWorkload as $member)
                        <li wire:key="team-member-{{ $member->id }}" class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                            <div class="flex min-w-0 items-center gap-3"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-sm font-semibold text-indigo-700">{{ strtoupper(substr($member->name, 0, 1)) }}</span><span class="min-w-0"><span class="block truncate text-sm font-medium text-slate-900">{{ $member->name }}@if ($member->id === auth()->id()) <span class="text-xs text-slate-500">(you)</span>@endif</span><span class="block truncate text-xs text-slate-500">{{ $member->email }} · {{ $member->team_open_tasks_count }} open · {{ $member->team_overdue_tasks_count }} overdue</span>@if ($member->isAway())<span class="mr-1 mt-1 inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">Away until {{ $member->away_until->format('M j') }}{{ $member->awayBackup ? ' · '.$member->awayBackup->name.' covering' : '' }}</span>@endif @if ($member->isFocusing())<span class="mr-1 mt-1 inline-flex rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-700">Focusing · back in {{ (int) ceil(now()->diffInMinutes($member->focus_until)) }} min</span>@endif @if ($this->memberCapacity[$member->id]['busy'] ?? false)<span title="{{ $this->memberCapacity[$member->id]['open_tasks'] }} open tasks, {{ $this->memberCapacity[$member->id]['week_points'] }} points due this week" class="mt-1 inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800">At capacity</span>@endif</span></div>
                            <div class="flex shrink-0 items-center gap-2">
                                @if ($member->id === $this->team->owner_id)
                                    <span class="text-xs font-semibold text-indigo-600">Owner</span>
                                @elseif (auth()->user()->can('update', $this->team))
                                    <select aria-label="Role for {{ $member->name }}" wire:change="updateMemberRole({{ $member->id }}, $event.target.value)" @disabled(auth()->id() !== $this->team->owner_id && $member->pivot->role === 'admin') class="rounded-md border border-slate-300 bg-white px-2 py-1 text-xs"><option value="member" @selected($member->pivot->role === 'member')>Member</option><option value="viewer" @selected($member->pivot->role === 'viewer')>Viewer</option>@if (auth()->id() === $this->team->owner_id)<option value="admin" @selected($member->pivot->role === 'admin')>Admin</option>@endif</select>
                                    <button type="button" wire:click="removeMember({{ $member->id }})" wire:confirm="Remove {{ $member->name }} from this team?" class="rounded px-2 py-1 text-xs font-medium text-red-600 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600">Remove</button>
                                @else
                                    <span class="text-xs font-medium capitalize text-slate-500">{{ $member->pivot->role }}</span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($this->pendingInvitations->isNotEmpty())
                    <h3 class="mt-5 text-xs font-semibold uppercase tracking-wide text-slate-500">Pending invitations</h3>
                    <ul class="mt-2 divide-y divide-slate-100">
                        @foreach ($this->pendingInvitations as $invitation)
                            <li wire:key="team-invitation-{{ $invitation->id }}" class="flex items-center justify-between gap-3 py-2">
                                <span class="min-w-0"><span class="block truncate text-sm font-medium text-slate-800">{{ $invitation->email }}</span><span class="block text-xs text-slate-500">{{ $invitation->role->label() }} · expires {{ $invitation->expires_at->diffForHumans() }}</span></span>
                                @can('update', $this->team)
                                    <button type="button" wire:click="revokeInvitation({{ $invitation->id }})" class="shrink-0 rounded px-2 py-1 text-xs font-medium text-red-600 hover:bg-red-50">Revoke</button>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </aside>
    </div>
</main>
