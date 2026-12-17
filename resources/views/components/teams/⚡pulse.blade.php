<?php

use App\Actions\Teams\HandOffWork;
use App\Models\Kudo;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamCheckIn;
use App\Models\User;
use App\Notifications\TaskNotification;
use App\Support\CheckIn;
use App\Support\TeamPulse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Team pulse: the member-first tools on one page. Capacity, focus, who is
 * waiting on whom, daily check-ins, handoffs and quiet credit with kudos.
 */
new #[Layout('layouts.app')] #[Title('Team pulse · Orbitasks')] class extends Component
{
    #[Locked]
    public int $teamId;

    public string $checkInBody = '';

    public string $awayUntil = '';

    public string $awayBackupId = '';

    public string $handoffNote = '';

    public string $kudosReceiverId = '';

    public string $kudosMessage = '';

    public ?string $statusMessage = null;

    public string $statusType = 'success';

    public function mount(int $team): void
    {
        $record = auth()->user()->teams()->findOrFail($team);
        $this->authorize('view', $record);
        $this->teamId = $record->id;
        $this->statusMessage = session('status');

        $posted = $this->postedToday();
        $this->checkInBody = $posted !== null
            ? $posted->body
            : CheckIn::asText(CheckIn::for(auth()->user(), $record->projects()->pluck('id')->all()));
    }

    #[Computed]
    public function team(): Team
    {
        return auth()->user()->teams()
            ->with(['members' => fn ($query) => $query->with('awayBackup:id,name')->orderBy('name')])
            ->findOrFail($this->teamId);
    }

    #[Computed]
    public function otherTeams()
    {
        return auth()->user()->teams()->whereKeyNot($this->teamId)->orderBy('name')->get(['teams.id', 'teams.name']);
    }

    #[Computed]
    public function capacity()
    {
        return TeamPulse::capacity($this->team);
    }

    #[Computed]
    public function moveSuggestion(): ?array
    {
        return TeamPulse::moveSuggestion($this->team);
    }

    #[Computed]
    public function waiting()
    {
        return TeamPulse::waitingOn($this->team);
    }

    #[Computed]
    public function postedCheckIns()
    {
        return $this->team->checkIns()
            ->with('user:id,name')
            ->whereDate('posted_on', today())
            ->latest('updated_at')
            ->get();
    }

    #[Computed]
    public function quietCredit()
    {
        return TeamPulse::quietCredit($this->team);
    }

    #[Computed]
    public function kudos()
    {
        return TeamPulse::kudosThisWeek($this->team);
    }

    #[Computed]
    public function myOpenTasks()
    {
        return Task::query()
            ->with('project:id,key,name')
            ->whereIn('project_id', $this->team->projects()->select('id'))
            ->where('assignee_id', auth()->id())
            ->whereHas('status', fn (Builder $status) => $status->where('is_complete', false))
            ->orderBy('due_date')
            ->limit(12)
            ->get();
    }

    public function moveSuggested(int $taskId, int $toUserId): void
    {
        $team = $this->team;
        $task = Task::query()->with('project')->whereIn('project_id', $team->projects()->select('id'))->findOrFail($taskId);
        $this->authorize('update', $task);
        $to = $team->members->firstWhere('id', $toUserId);
        abort_unless($to instanceof User && $task->project instanceof Project && $task->project->canEditTasks($to), 403);

        $task->update(['assignee_id' => $to->id]);

        unset($this->capacity, $this->moveSuggestion);
        $this->feedback($task->issueKey().' '.$task->title.' moved to '.$to->name.'.');
    }

    public function nudge(int $dependencyId): void
    {
        $pair = $this->waiting->firstWhere('dependency_id', $dependencyId);
        abort_if($pair === null, 404);

        $blocker = $pair['blocker'];
        $assignee = $blocker->assignee_id !== null ? User::query()->find($blocker->assignee_id) : null;

        if ($assignee === null || $assignee->id === auth()->id()) {
            $this->feedback('There is nobody else to nudge on this one.', 'error');

            return;
        }

        if ($pair['nudged_at'] !== null && $pair['nudged_at']->gt(now()->subDay())) {
            $this->feedback($assignee->name.' was already nudged about this today.', 'error');

            return;
        }

        $assignee->notify(new TaskNotification(
            kind: 'nudged',
            taskId: $blocker->id,
            projectId: $blocker->project_id,
            taskTitle: $blocker->title,
            projectName: $blocker->project->name,
            actorId: (int) auth()->id(),
            actorName: auth()->user()->name,
        ));
        DB::table('task_dependencies')->where('id', $dependencyId)->update(['nudged_at' => now()]);

        unset($this->waiting);
        $this->feedback('Nudged '.$assignee->name.' about '.$blocker->issueKey().'.');
    }

    public function startFocus(): void
    {
        auth()->user()->startFocus(90);
        $this->redirectRoute('teams.pulse', ['team' => $this->teamId], navigate: true);
    }

    public function postCheckIn(): void
    {
        $validated = $this->validate(['checkInBody' => ['required', 'string', 'max:2000']], [], ['checkInBody' => 'update']);
        $posted = $this->postedToday();

        if ($posted !== null) {
            $posted->update(['body' => $validated['checkInBody']]);
        } else {
            $this->team->checkIns()->create([
                'user_id' => auth()->id(),
                'posted_on' => today(),
                'body' => $validated['checkInBody'],
            ]);
        }

        unset($this->postedCheckIns);
        $this->feedback('Your update for today is posted.');
    }

    public function handOff(HandOffWork $handOffWork): void
    {
        $team = $this->team;
        $memberIds = $team->members->pluck('id')->map(fn ($id): int => (int) $id)->all();
        abort_unless(in_array(auth()->id(), $memberIds, true), 403);

        $validated = $this->validate([
            'awayUntil' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(90)->toDateString()],
            'awayBackupId' => ['required', 'integer', Rule::in(array_values(array_diff($memberIds, [auth()->id()])))],
            'handoffNote' => ['nullable', 'string', 'max:500'],
        ], [
            'awayUntil.before_or_equal' => 'Pick a return date within the next 90 days.',
            'awayBackupId.in' => 'Pick a teammate on this team.',
        ], ['awayUntil' => 'return date', 'awayBackupId' => 'backup', 'handoffNote' => 'note']);

        $backup = User::query()->findOrFail((int) $validated['awayBackupId']);
        $handed = $handOffWork->handle($team, auth()->user(), $backup, CarbonImmutable::parse($validated['awayUntil']), $validated['handoffNote'] ?? null);

        $this->reset('awayUntil', 'awayBackupId', 'handoffNote');
        unset($this->team, $this->capacity, $this->moveSuggestion, $this->myOpenTasks);
        $this->feedback($handed === 0
            ? 'You are marked away. You had no open tasks here to hand over.'
            : 'You are marked away. '.$handed.' open '.Str::plural('task', $handed).' moved to '.$backup->name.'.');
    }

    public function comeBack(HandOffWork $handOffWork): void
    {
        $handOffWork->endAway(auth()->user());
        unset($this->team, $this->capacity);
        $this->feedback('Welcome back. Tasks your backup picked up stay with them until you move them back.');
    }

    public function giveKudos(): void
    {
        $memberIds = $this->team->members->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $validated = $this->validate([
            'kudosReceiverId' => ['required', 'integer', Rule::in(array_values(array_diff($memberIds, [auth()->id()])))],
            'kudosMessage' => ['required', 'string', 'max:280'],
        ], ['kudosReceiverId.in' => 'Pick a teammate on this team.'], ['kudosReceiverId' => 'teammate', 'kudosMessage' => 'message']);

        $kudo = Kudo::query()->create([
            'team_id' => $this->teamId,
            'giver_id' => auth()->id(),
            'receiver_id' => (int) $validated['kudosReceiverId'],
            'message' => trim($validated['kudosMessage']),
        ]);

        $this->reset('kudosReceiverId', 'kudosMessage');
        unset($this->kudos);
        $this->feedback('Kudos sent to '.$this->team->members->firstWhere('id', $kudo->receiver_id)?->name.'.');
    }

    private function postedToday(): ?TeamCheckIn
    {
        return TeamCheckIn::query()
            ->where('team_id', $this->teamId)
            ->where('user_id', auth()->id())
            ->whereDate('posted_on', today())
            ->first();
    }

    private function feedback(string $message, string $type = 'success'): void
    {
        $this->statusMessage = $message;
        $this->statusType = $type;
    }
};
?>

@php
    $me = auth()->user();
    $avatarTints = ['bg-indigo-500', 'bg-emerald-600', 'bg-amber-500', 'bg-blue-500', 'bg-red-600', 'bg-teal-600'];
    $tint = fn (int $id): string => $avatarTints[$id % count($avatarTints)];
    $initials = fn (string $name): string => Str::of($name)->explode(' ')->filter()->take(2)->map(fn ($part) => Str::upper(Str::substr($part, 0, 1)))->implode('');
    $credit = $this->quietCredit;
    $members = $this->team->members;
@endphp

<main class="mx-auto w-full max-w-7xl flex-1 px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
    <section class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">{{ $this->team->name }} · this week</p>
            <h1 class="mt-2 font-display text-4xl font-extrabold tracking-tight text-slate-900 sm:text-5xl">Team pulse<span class="font-serif font-normal italic text-indigo-500">.</span></h1>
            <p class="mt-2 max-w-2xl text-base text-slate-600">Fewer status meetings, fairer workloads, and no one stuck waiting. Six tools for the people doing the work.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @foreach ($this->otherTeams as $other)
                <a href="{{ route('teams.pulse', $other->id) }}" wire:navigate class="rounded-full border border-slate-200 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 shadow-soft hover:text-slate-900">{{ $other->name }}</a>
            @endforeach
            <a href="{{ route('teams.show', $this->team) }}" wire:navigate class="rounded-full border border-slate-200 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 shadow-soft hover:text-slate-900">Team settings</a>
        </div>
    </section>

    @if ($statusMessage)
        <p @if ($statusType === 'error') role="alert" @else role="status" @endif @class(['mt-6 rounded-2xl border px-4 py-3 text-sm font-medium', 'border-emerald-200 bg-emerald-50 text-emerald-800' => $statusType === 'success', 'border-red-200 bg-red-50 text-red-800' => $statusType === 'error'])>{{ $statusMessage }}</p>
    @endif

    <div class="mt-8 grid gap-5 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        {{-- Capacity check --}}
        <section class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft" aria-labelledby="capacity-heading">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="capacity-heading" class="font-display text-xl font-bold text-slate-900">Capacity check</h2>
                    <p class="mt-1 text-sm leading-6 text-slate-600">Story points due this week and open tasks, against what counts as full ({{ TeamPulse::WEEK_POINTS_LIMIT }} points or {{ TeamPulse::OPEN_TASK_LIMIT }} open tasks). Assigning to someone who is full shows a warning.</p>
                </div>
                <span class="shrink-0 rounded-full bg-slate-900 px-2.5 py-1 text-[11px] font-semibold text-slate-50">Only in Orbitasks</span>
            </div>
            <ul class="flex flex-col gap-3">
                @foreach ($this->capacity as $row)
                    <li wire:key="capacity-{{ $row['user']->id }}" class="flex items-center gap-3">
                        <span @class(['flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-[11px] font-bold text-white', $tint($row['user']->id)]) aria-hidden="true">{{ $initials($row['user']->name) }}</span>
                        <span class="w-28 shrink-0 truncate text-sm font-semibold text-slate-900">{{ $row['user']->id === $me->id ? 'You' : $row['user']->name }}</span>
                        <span class="h-3 flex-1 rounded-full bg-slate-100" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $row['percent'] }}" aria-label="{{ $row['user']->name }} load">
                            <span @class(['block h-3 rounded-full', 'bg-red-600' => $row['busy'], 'bg-amber-400' => ! $row['busy'] && $row['percent'] > 60, 'bg-emerald-600' => ! $row['busy'] && $row['percent'] <= 60]) style="width: {{ max(4, $row['percent']) }}%"></span>
                        </span>
                        <span @class(['w-32 shrink-0 text-right text-xs font-bold', 'text-red-800' => $row['busy'], 'text-slate-800' => ! $row['busy']])>{{ $row['week_points'] }} / {{ TeamPulse::WEEK_POINTS_LIMIT }} pts · {{ $row['open_tasks'] }} open</span>
                        @if ($row['user']->isAway())
                            <span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">Away</span>
                        @elseif ($row['busy'])
                            <span class="shrink-0 rounded-full bg-red-100 px-2 py-0.5 text-[11px] font-semibold text-red-800">Over</span>
                        @elseif ($row['room'])
                            <span class="shrink-0 rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">Has room</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($suggestion = $this->moveSuggestion)
                <div class="flex flex-col gap-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm leading-6 text-slate-800 sm:flex-row sm:items-center">
                    <b class="shrink-0 text-amber-900">Heads up</b>
                    <span>{{ $suggestion['from']->name }} is over capacity. Move <b>{{ $suggestion['task']->issueKey() }} {{ $suggestion['task']->title }}</b>@if ($suggestion['task']->story_points) ({{ $suggestion['task']->story_points }} pts)@endif to {{ $suggestion['to']->name }}?</span>
                    @can('update', $suggestion['task'])
                        <button type="button" wire:click="moveSuggested({{ $suggestion['task']->id }}, {{ $suggestion['to']->id }})" class="shrink-0 rounded-full bg-slate-900 px-4 py-2 text-sm font-semibold text-slate-50 hover:bg-slate-800 sm:ml-auto">Move it</button>
                    @endcan
                </div>
            @endif
        </section>

        {{-- Focus mode --}}
        <section class="flex flex-col gap-3 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft" aria-labelledby="focus-heading">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="focus-heading" class="font-display text-xl font-bold text-slate-900">Focus mode</h2>
                    <p class="mt-1 text-sm leading-6 text-slate-600">Turn on focus and pings wait. Teammates see when you're back, so nobody chases you.</p>
                </div>
                <span class="shrink-0 rounded-full bg-slate-900 px-2.5 py-1 text-[11px] font-semibold text-slate-50">Only in Orbitasks</span>
            </div>
            <ul class="flex flex-col gap-2">
                @foreach ($members as $member)
                    <li wire:key="focus-{{ $member->id }}" @class(['flex items-center gap-3 rounded-2xl px-3 py-2.5', 'bg-indigo-50' => $member->isFocusing(), 'border border-slate-200 bg-slate-50' => ! $member->isFocusing()])>
                        <span @class(['flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-[11px] font-bold text-white', $tint($member->id)]) aria-hidden="true">{{ $initials($member->name) }}</span>
                        <span class="min-w-0 flex-1 text-sm">
                            <b class="text-slate-900">{{ $member->id === $me->id ? 'You' : $member->name }}</b>
                            @if ($member->isAway())
                                {{ $member->id === $me->id ? 'are' : 'is' }} away
                                <span class="block text-xs text-slate-600">Away until {{ $member->away_until->format('M j') }}{{ $member->awayBackup ? ' · '.$member->awayBackup->name.' covering' : '' }}</span>
                            @elseif ($member->isFocusing())
                                {{ $member->id === $me->id ? 'are' : 'is' }} focusing
                                <span class="block text-xs text-slate-600">Focusing · back in {{ (int) ceil(now()->diffInMinutes($member->focus_until)) }} min</span>
                            @else
                                {{ $member->id === $me->id ? 'are' : 'is' }} available
                            @endif
                        </span>
                        <span @class(['h-2.5 w-2.5 shrink-0 rounded-full', 'bg-indigo-500' => $member->isFocusing(), 'bg-slate-300' => $member->isAway(), 'bg-emerald-600' => ! $member->isFocusing() && ! $member->isAway()]) aria-hidden="true"></span>
                    </li>
                @endforeach
            </ul>
            @unless ($me->isFocusing())
                <button type="button" wire:click="startFocus" class="mt-auto min-h-11 rounded-full bg-indigo-500 px-4 text-sm font-semibold text-white shadow-soft hover:bg-indigo-600">Start 90-min focus</button>
            @endunless
        </section>
    </div>

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        {{-- Waiting clocks --}}
        <section class="flex flex-col gap-3 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft" aria-labelledby="waiting-heading">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="waiting-heading" class="font-display text-xl font-bold text-slate-900">Unblock requests</h2>
                    <p class="mt-1 text-sm leading-6 text-slate-600">Work that waits on another task. The clock shows how long it has been stuck; nudge the owner once a day.</p>
                </div>
                <span class="shrink-0 rounded-full bg-slate-900 px-2.5 py-1 text-[11px] font-semibold text-slate-50">Only in Orbitasks</span>
            </div>
            @forelse ($this->waiting as $pair)
                @php($hours = (int) floor($pair['since']->diffInHours(now())))
                @php($blockerOwner = $pair['blocker']->assignee)
                <div wire:key="waiting-{{ $pair['dependency_id'] }}" @class(['flex items-center gap-3 rounded-2xl px-3 py-3', 'border border-red-200 bg-red-50/40' => $hours >= 24, 'border border-slate-200 bg-slate-50' => $hours < 24])>
                    <span @class(['flex h-14 w-14 shrink-0 flex-col items-center justify-center rounded-2xl', 'bg-red-100 text-red-800' => $hours >= 24, 'bg-amber-50 text-amber-900' => $hours < 24])>
                        <b class="font-display text-lg leading-none">{{ $hours >= 48 ? (int) floor($hours / 24).'d' : $hours.'h' }}</b>
                        <span class="text-[10px] font-bold">waiting</span>
                    </span>
                    <span class="min-w-0 flex-1 text-sm leading-6">
                        <b>{{ $pair['waiting']->assignee?->name ?? 'Unassigned work' }}</b> {{ $pair['waiting']->assignee ? 'is' : '' }} blocked on
                        <a href="{{ route('projects.tasks.edit', [$pair['blocker']->project_id, $pair['blocker']->id]) }}" wire:navigate class="font-semibold text-slate-900 underline-offset-2 hover:underline">{{ $pair['blocker']->issueKey() }} {{ $pair['blocker']->title }}</a>
                        <span class="block text-xs text-slate-600">
                            For {{ $pair['waiting']->issueKey() }} {{ $pair['waiting']->title }} · waiting on {{ $blockerOwner === null ? 'nobody yet' : ($blockerOwner->id === $me->id ? 'you' : $blockerOwner->name) }}@if ($pair['nudged_at']) · nudged {{ $pair['nudged_at']->diffForHumans() }}@endif
                        </span>
                    </span>
                    @if ($blockerOwner !== null && $blockerOwner->id === $me->id)
                        <a href="{{ route('projects.tasks.edit', [$pair['blocker']->project_id, $pair['blocker']->id]) }}" wire:navigate class="shrink-0 rounded-full bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Unblock</a>
                    @elseif ($blockerOwner !== null && ($pair['nudged_at'] === null || $pair['nudged_at']->lt(now()->subDay())))
                        <button type="button" wire:click="nudge({{ $pair['dependency_id'] }})" class="shrink-0 rounded-full border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-800 hover:bg-slate-50">Nudge</button>
                    @endif
                </div>
            @empty
                <p class="rounded-2xl border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500">Nobody is waiting on anyone. Link a blocker on a task and it shows up here with a clock.</p>
            @endforelse
        </section>

        {{-- Auto check-in --}}
        <section class="flex flex-col gap-3 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft" aria-labelledby="check-in-heading">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="check-in-heading" class="font-display text-xl font-bold text-slate-900">Auto check-in</h2>
                    <p class="mt-1 text-sm leading-6 text-slate-600">No stand-up meeting. Your update is drafted from what you moved since yesterday; tweak it and post.</p>
                </div>
                <span class="shrink-0 rounded-full bg-slate-900 px-2.5 py-1 text-[11px] font-semibold text-slate-50">Only in Orbitasks</span>
            </div>
            <form wire:submit="postCheckIn" class="flex flex-col gap-3">
                <label for="check-in-body" class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Your update · drafted for you</label>
                <textarea id="check-in-body" wire:model="checkInBody" rows="6" maxlength="2000" class="w-full rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm leading-6 text-slate-800 focus:border-indigo-400 focus:ring-indigo-400"></textarea>
                @error('checkInBody')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span class="text-sm text-slate-600">{{ $this->postedCheckIns->count() }} of {{ $members->count() }} {{ Str::plural('teammate', $members->count()) }} posted today</span>
                    <button type="submit" class="min-h-10 rounded-full bg-indigo-500 px-4 text-sm font-semibold text-white shadow-soft hover:bg-indigo-600">Post update</button>
                </div>
            </form>
            @if ($this->postedCheckIns->isNotEmpty())
                <ul class="flex flex-col gap-2 border-t border-slate-100 pt-3">
                    @foreach ($this->postedCheckIns as $posted)
                        <li wire:key="check-in-{{ $posted->id }}" class="rounded-2xl bg-slate-50 px-4 py-3 text-sm">
                            <b class="text-slate-900">{{ $posted->user->name }}</b> <span class="text-xs text-slate-500">{{ $posted->updated_at->diffForHumans() }}</span>
                            <p class="mt-1 whitespace-pre-line leading-6 text-slate-700">{{ $posted->body }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        {{-- Handoff mode --}}
        <section class="flex flex-col gap-3 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft" aria-labelledby="handoff-heading">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="handoff-heading" class="font-display text-xl font-bold text-slate-900">Handoff mode</h2>
                    <p class="mt-1 text-sm leading-6 text-slate-600">Going on leave? Pick who covers, leave a short note, and your open work here moves to them.</p>
                </div>
                <span class="shrink-0 rounded-full bg-slate-900 px-2.5 py-1 text-[11px] font-semibold text-slate-50">Only in Orbitasks</span>
            </div>
            @foreach ($members->filter(fn ($member) => $member->isAway()) as $away)
                <div wire:key="away-{{ $away->id }}" class="flex flex-wrap items-center gap-2 rounded-2xl bg-emerald-50 px-4 py-3 text-sm">
                    <b class="text-emerald-900">{{ $away->name }} · away until {{ $away->away_until->format('M j') }}</b>
                    @if ($away->awayBackup)<span class="text-emerald-900 sm:ml-auto">{{ $away->awayBackup->name }} covering</span>@endif
                </div>
            @endforeach
            @if ($me->isAway())
                <button type="button" wire:click="comeBack" class="min-h-10 rounded-full border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-800 hover:bg-slate-50">I'm back</button>
            @elseif ($members->count() < 2)
                <p class="rounded-2xl border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500">Invite a teammate to hand your work to them while you're out.</p>
            @else
                @if ($this->myOpenTasks->isNotEmpty())
                    <ul class="flex flex-col divide-y divide-slate-100 text-sm">
                        @foreach ($this->myOpenTasks as $task)
                            <li wire:key="handoff-task-{{ $task->id }}" class="flex items-center gap-2 py-2"><b class="shrink-0">{{ $task->issueKey() }}</b><span class="min-w-0 flex-1 truncate">{{ $task->title }}</span><span class="text-slate-400" aria-hidden="true">→</span><span class="shrink-0 rounded-full border border-dashed border-slate-300 px-2.5 py-0.5 text-xs font-semibold text-slate-600">your backup</span></li>
                        @endforeach
                    </ul>
                @endif
                <form wire:submit="handOff" class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="away-until" class="block text-sm font-medium text-slate-800">Back after</label>
                        <input id="away-until" type="date" wire:model="awayUntil" min="{{ today()->toDateString() }}" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
                        @error('awayUntil')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="away-backup" class="block text-sm font-medium text-slate-800">Who covers</label>
                        <select id="away-backup" wire:model="awayBackupId" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
                            <option value="">Pick a teammate</option>
                            @foreach ($members->where('id', '!=', $me->id) as $member)
                                <option value="{{ $member->id }}">{{ $member->name }}</option>
                            @endforeach
                        </select>
                        @error('awayBackupId')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="handoff-note" class="block text-sm font-medium text-slate-800">Note for your backup <span class="font-normal text-slate-500">(optional, added to each task)</span></label>
                        <textarea id="handoff-note" wire:model="handoffNote" rows="2" maxlength="500" placeholder="Where things stand and who to ask." class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm"></textarea>
                        @error('handoffNote')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <button type="submit" class="min-h-10 rounded-full bg-slate-900 px-4 text-sm font-semibold text-slate-50 hover:bg-slate-800 sm:col-span-2">Hand off and go away</button>
                </form>
            @endif
        </section>

        {{-- Quiet credit --}}
        <section class="flex flex-col gap-3 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft" aria-labelledby="quiet-credit-heading">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="quiet-credit-heading" class="font-display text-xl font-bold text-slate-900">Quiet credit</h2>
                    <p class="mt-1 text-sm leading-6 text-slate-600">Reviews, unblocking and helping others rarely show up on a board. They count here, over the last 7 days.</p>
                </div>
                <span class="shrink-0 rounded-full bg-slate-900 px-2.5 py-1 text-[11px] font-semibold text-slate-50">Only in Orbitasks</span>
            </div>
            <div class="grid grid-cols-3 gap-2.5">
                <div class="flex flex-col gap-1 rounded-2xl bg-blue-100 p-3.5"><b class="font-display text-3xl">{{ $credit->sum('reviews') }}</b><span class="text-xs font-semibold text-blue-800">{{ Str::plural('review', $credit->sum('reviews')) }} for others</span></div>
                <div class="flex flex-col gap-1 rounded-2xl bg-emerald-100 p-3.5"><b class="font-display text-3xl">{{ $credit->sum('unblocks') }}</b><span class="text-xs font-semibold text-emerald-800">{{ Str::plural('unblock', $credit->sum('unblocks')) }}</span></div>
                <div class="flex flex-col gap-1 rounded-2xl bg-amber-100 p-3.5"><b class="font-display text-3xl">{{ $this->kudos->count() }}</b><span class="text-xs font-semibold text-amber-900">kudos this week</span></div>
            </div>
            @if ($credit->isNotEmpty())
                <ul class="flex flex-col gap-1.5 text-sm">
                    @foreach ($credit as $row)
                        <li wire:key="credit-{{ $row['user']->id }}" class="flex items-center justify-between gap-3"><span class="font-semibold text-slate-900">{{ $row['user']->name }}</span><span class="text-xs text-slate-600">{{ $row['reviews'] }} {{ Str::plural('review', $row['reviews']) }} · {{ $row['helpful_comments'] }} {{ Str::plural('comment', $row['helpful_comments']) }} · {{ $row['unblocks'] }} {{ Str::plural('unblock', $row['unblocks']) }}</span></li>
                    @endforeach
                </ul>
            @endif
            @foreach ($this->kudos->take(4) as $kudo)
                <p wire:key="kudo-{{ $kudo->id }}" class="flex items-start gap-2.5 text-sm leading-6">
                    <span @class(['flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-[10px] font-bold text-white', $tint($kudo->giver_id)]) aria-hidden="true">{{ $initials($kudo->giver->name) }}</span>
                    <span><b>{{ $kudo->giver->name }}</b> gave kudos to <b>{{ $kudo->receiver->name }}</b>: “{{ $kudo->message }}”</span>
                </p>
            @endforeach
            @if ($members->count() > 1)
                <form wire:submit="giveKudos" class="mt-auto flex flex-col gap-2 border-t border-slate-100 pt-3 sm:flex-row">
                    <label for="kudos-receiver" class="sr-only">Teammate</label>
                    <select id="kudos-receiver" wire:model="kudosReceiverId" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm sm:w-40">
                        <option value="">Kudos to…</option>
                        @foreach ($members->where('id', '!=', $me->id) as $member)
                            <option value="{{ $member->id }}">{{ $member->name }}</option>
                        @endforeach
                    </select>
                    <label for="kudos-message" class="sr-only">Message</label>
                    <input id="kudos-message" wire:model="kudosMessage" maxlength="280" placeholder="Thanks for…" class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
                    <button type="submit" class="min-h-10 rounded-full bg-indigo-500 px-4 text-sm font-semibold text-white hover:bg-indigo-600">Send</button>
                </form>
                @error('kudosReceiverId')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                @error('kudosMessage')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            @endif
        </section>
    </div>
</main>
