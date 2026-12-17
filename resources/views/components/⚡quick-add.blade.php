<?php

use App\Enums\StatusCategory;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\QuickAddParser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The ⌘K / Ctrl+K box: type "Fix login bug @sara tomorrow !high #web" to create a task,
 * or a title or key such as WEB-12 to jump to an existing one.
 */
new class extends Component
{
    public string $input = '';

    public ?string $createdMessage = null;

    public ?string $createdUrl = null;

    /**
     * @return array{title: string, person: ?string, project: ?string, priority: ?string, due_date: ?string}
     */
    #[Computed]
    public function parsed(): array
    {
        return QuickAddParser::parse($this->input);
    }

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return Project::query()->inCurrentWorkspace(auth()->user())->latest('updated_at')->get();
    }

    #[Computed]
    public function targetProject(): ?Project
    {
        $wanted = $this->parsed['project'];

        if ($wanted === null) {
            return $this->projects->first(fn (Project $project): bool => auth()->user()->can('create', [Task::class, $project]));
        }

        $wanted = Str::lower($wanted);

        return $this->projects->first(fn (Project $project): bool => Str::lower((string) $project->key) === $wanted)
            ?? $this->projects->first(fn (Project $project): bool => Str::startsWith(Str::slug($project->name), Str::slug($wanted)));
    }

    #[Computed]
    public function targetAssignee(): ?User
    {
        $wanted = $this->parsed['person'];

        if ($wanted === null || $this->targetProject === null) {
            return null;
        }

        $wanted = Str::lower($wanted);

        return $this->targetProject->assignableMembers()->first(function (User $member) use ($wanted): bool {
            $name = Str::lower($member->name);

            return Str::before(Str::lower($member->email), '@') === $wanted
                || Str::slug($name, '') === Str::slug($wanted, '')
                || Str::startsWith($name, $wanted);
        });
    }

    /**
     * Existing tasks that match what is typed, to jump to instead of creating.
     *
     * @return Collection<int, Task>
     */
    #[Computed]
    public function matches(): Collection
    {
        $search = trim($this->input);

        if (mb_strlen($search) < 2) {
            return collect();
        }

        $keyMatch = preg_match('/^([A-Za-z][A-Za-z0-9]{1,9})-(\d+)$/', $search, $parts) === 1;

        return Task::query()
            ->with('project:id,key,name')
            ->whereIn('project_id', $this->projects->pluck('id'))
            ->when(
                $keyMatch,
                fn (Builder $query) => $query->where('number', (int) $parts[2])
                    ->whereHas('project', fn (Builder $project) => $project->whereRaw('upper(key) = ?', [Str::upper($parts[1])])),
                fn (Builder $query) => $query->whereLike('title', '%'.$search.'%'),
            )
            ->latest('updated_at')
            ->limit(5)
            ->get();
    }

    public function create(): void
    {
        $parsed = $this->parsed;
        $project = $this->targetProject;

        if (trim($parsed['title']) === '') {
            $this->addError('input', 'Type what needs doing, for example: Fix login bug @sara tomorrow !high');

            return;
        }

        if ($project === null) {
            $this->addError('input', $parsed['project'] !== null
                ? 'No project matches #'.$parsed['project'].' in this workspace.'
                : 'Create a project first, then add tasks to it.');

            return;
        }

        $this->authorize('create', [Task::class, $project]);

        if ($parsed['person'] !== null && $this->targetAssignee === null) {
            $this->addError('input', 'Nobody called @'.$parsed['person'].' can be assigned in '.$project->name.'.');

            return;
        }

        $status = $project->statuses()->where('category', StatusCategory::Todo->value)->first()
            ?? $project->statuses()->firstOrFail();

        $task = DB::transaction(fn (): Task => $project->tasks()->create([
            'user_id' => auth()->id(),
            'project_status_id' => $status->id,
            'assignee_id' => $this->targetAssignee?->id,
            'title' => Str::limit($parsed['title'], 180, ''),
            'type' => 'task',
            'priority' => $parsed['priority'] ?? 'medium',
            'due_date' => $parsed['due_date'],
        ]));

        $this->createdMessage = 'Created '.$task->issueKey($project).' in '.$project->name.'.';
        $this->createdUrl = route('projects.tasks.edit', ['project' => $project->id, 'task' => $task->id]);
        $this->reset('input');
        $this->resetValidation();
        $this->dispatch('task-modal-refresh');
    }

    public function updatedInput(): void
    {
        $this->resetValidation();
        $this->createdMessage = null;
    }
};
?>

<div
    x-data="{ open: false }"
    x-on:keydown.window.prevent.cmd.k="open = true; $nextTick(() => $refs.quickAddInput.focus())"
    x-on:keydown.window.prevent.ctrl.k="open = true; $nextTick(() => $refs.quickAddInput.focus())"
    x-on:keydown.escape.window="open = false"
>
    <button type="button" x-on:click="open = true; $nextTick(() => $refs.quickAddInput.focus())" class="inline-flex h-10 items-center gap-2 rounded-full border border-slate-200 bg-white px-3 text-sm text-slate-500 shadow-soft transition hover:text-slate-900 hover:shadow-lift focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
        <span class="hidden sm:inline">Quick add</span>
        <kbd class="hidden rounded-md border border-slate-200 px-1.5 font-sans text-[11px] text-slate-400 lg:inline">⌘K</kbd>
    </button>

    @teleport('body')
    <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-[60] flex items-start justify-center bg-slate-950/40 p-4 pt-[12vh] backdrop-blur-sm" x-on:click.self="open = false">
        <section role="dialog" aria-modal="true" aria-label="Quick add a task" class="w-full max-w-xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-lift" x-trap.noscroll="open">
            <form wire:submit="create" class="border-b border-slate-100 p-4">
                <label for="quick-add-input" class="sr-only">Describe the task</label>
                <input
                    id="quick-add-input"
                    x-ref="quickAddInput"
                    type="text"
                    wire:model.live.debounce.200ms="input"
                    autocomplete="off"
                    maxlength="300"
                    placeholder="Fix login bug @sara tomorrow !high #web"
                    class="w-full border-0 bg-transparent p-1 font-display text-lg text-slate-900 outline-none placeholder:text-slate-400 focus:ring-0"
                >
                @error('input') <p role="alert" class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
            </form>

            @php($parsed = $this->parsed)
            <div class="space-y-4 p-4">
                @if ($createdMessage)
                    <p role="status" class="flex items-center justify-between gap-3 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                        <span>{{ $createdMessage }}</span>
                        <a href="{{ $createdUrl }}" wire:navigate class="shrink-0 font-semibold underline">Open</a>
                    </p>
                @endif

                @if (trim($input) !== '')
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Press Enter to create</p>
                        <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                            <span class="font-medium text-slate-900">{{ $parsed['title'] !== '' ? $parsed['title'] : 'Untitled' }}</span>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs text-slate-700">{{ $this->targetProject?->name ?? 'No project' }}</span>
                            @if ($parsed['person'])
                                <span @class(['rounded-full px-2.5 py-0.5 text-xs', 'bg-indigo-50 text-indigo-700' => $this->targetAssignee, 'bg-red-50 text-red-700' => ! $this->targetAssignee])>{{ $this->targetAssignee?->name ?? '@'.$parsed['person'].' not found' }}</span>
                            @endif
                            @if ($this->targetAssignee && ($warning = \App\Support\TeamPulse::capacityWarning($this->targetAssignee)))
                                <span class="basis-full rounded-xl bg-amber-50 px-3 py-1.5 text-xs text-amber-800">{{ $warning }}</span>
                            @endif
                            @if ($parsed['priority'])
                                <span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs capitalize text-amber-800">{{ $parsed['priority'] }}</span>
                            @endif
                            @if ($parsed['due_date'])
                                <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs text-emerald-700">Due {{ \Carbon\CarbonImmutable::parse($parsed['due_date'])->format('D, M j') }}</span>
                            @endif
                        </div>
                    </div>

                    @if ($this->matches->isNotEmpty())
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Jump to</p>
                            <ul class="mt-2 space-y-1">
                                @foreach ($this->matches as $match)
                                    <li wire:key="quick-add-match-{{ $match->id }}">
                                        <a href="{{ route('projects.tasks.edit', ['project' => $match->project_id, 'task' => $match->id]) }}" wire:navigate class="flex items-center gap-3 rounded-xl px-3 py-2 text-sm hover:bg-slate-100 focus:bg-slate-100 focus:outline-none">
                                            <span class="shrink-0 font-mono text-[11px] text-slate-500">{{ $match->issueKey($match->project) }}</span>
                                            <span class="min-w-0 flex-1 truncate text-slate-900">{{ $match->title }}</span>
                                            <span class="shrink-0 text-xs text-slate-500">{{ $match->project->name }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @else
                    <ul class="grid gap-2 text-sm text-slate-600 sm:grid-cols-2">
                        <li><code class="rounded bg-slate-100 px-1.5 text-slate-800">@name</code> assigns it</li>
                        <li><code class="rounded bg-slate-100 px-1.5 text-slate-800">#WEB</code> picks the project</li>
                        <li><code class="rounded bg-slate-100 px-1.5 text-slate-800">!high</code> sets priority</li>
                        <li><code class="rounded bg-slate-100 px-1.5 text-slate-800">tomorrow</code>, <code class="rounded bg-slate-100 px-1.5 text-slate-800">friday</code> set the due date</li>
                        <li class="sm:col-span-2">Type a task key like <code class="rounded bg-slate-100 px-1.5 text-slate-800">WEB-12</code> to jump to it.</li>
                    </ul>
                @endif
            </div>
        </section>
    </div>
    @endteleport
</div>
