<?php

use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Blocked by" and "Blocking" links for one task, inside the same project.
 */
new class extends Component
{
    #[Locked]
    public int $projectId;

    #[Locked]
    public int $taskId;

    #[Locked]
    public bool $modal = false;

    public string $search = '';

    public ?string $feedback = null;

    public function mount(int $projectId, int $taskId, bool $modal = false): void
    {
        $task = $this->findProject($projectId)->tasks()->findOrFail($taskId);
        $this->authorize('view', $task);
        $this->projectId = $projectId;
        $this->taskId = $task->id;
        $this->modal = $modal;
    }

    #[Computed]
    public function project(): Project
    {
        return $this->findProject($this->projectId);
    }

    #[Computed]
    public function task(): Task
    {
        return $this->project->tasks()->findOrFail($this->taskId);
    }

    #[Computed]
    public function canEdit(): bool
    {
        return auth()->user()->can('update', $this->task);
    }

    /**
     * @return Collection<int, Task>
     */
    #[Computed]
    public function blockedBy(): Collection
    {
        return $this->task->blockedBy()->with(['status', 'assignee:id,name'])->orderBy('number')->get();
    }

    /**
     * @return Collection<int, Task>
     */
    #[Computed]
    public function blocking(): Collection
    {
        return $this->task->blocking()->with(['status', 'assignee:id,name'])->orderBy('number')->get();
    }

    /**
     * Tasks in this project that match the search by title, number or key.
     *
     * @return Collection<int, Task>
     */
    #[Computed]
    public function candidates(): Collection
    {
        $search = trim($this->search);

        if ($search === '' || ! $this->canEdit) {
            return collect();
        }

        $number = preg_match('/^(?:'.preg_quote((string) $this->project->key, '/').'-|#)?(\d+)$/i', $search, $matches) === 1
            ? (int) $matches[1]
            : null;
        $linkedIds = $this->blockedBy->pluck('id')->push($this->taskId)->all();

        return $this->project->tasks()
            ->with('status')
            ->whereNotIn('id', $linkedIds)
            ->where(fn (Builder $query) => $query
                ->whereLike('title', '%'.$search.'%')
                ->when($number !== null, fn (Builder $query) => $query->orWhere('number', $number)))
            ->orderBy('number')
            ->limit(8)
            ->get();
    }

    public function addBlocker(int $blockingTaskId): void
    {
        $task = $this->task;
        $this->authorize('update', $task);
        $blocker = $this->project->tasks()->findOrFail($blockingTaskId);

        if ($task->wouldCreateDependencyCycle($blocker)) {
            $this->feedback = $blocker->issueKey($this->project).' already waits on this task, so it cannot block it too.';

            return;
        }

        DB::transaction(function () use ($task, $blocker): void {
            $task->blockedBy()->syncWithoutDetaching([$blocker->id]);
            $task->recordActivity('updated', ['blocked_by' => ['from' => null, 'to' => $blocker->issueKey($this->project).' '.$blocker->title]]);
        });

        $this->reset('search', 'feedback');
        unset($this->blockedBy, $this->candidates);
        $this->dispatch('task-modal-refresh');
    }

    public function removeBlocker(int $blockingTaskId): void
    {
        $task = $this->task;
        $this->authorize('update', $task);
        $blocker = $task->blockedBy()->findOrFail($blockingTaskId);

        DB::transaction(function () use ($task, $blocker): void {
            $task->blockedBy()->detach($blocker->id);
            $task->recordActivity('updated', ['blocked_by' => ['from' => $blocker->issueKey($this->project).' '.$blocker->title, 'to' => null]]);
        });

        $this->feedback = null;
        unset($this->blockedBy, $this->candidates);
        $this->dispatch('task-modal-refresh');
    }

    public function openTask(int $linkedTaskId): void
    {
        $linked = $this->project->tasks()->findOrFail($linkedTaskId);
        $this->authorize('view', $linked);

        if ($this->modal) {
            $this->dispatch('task-modal-open', taskId: $linked->id);

            return;
        }

        $this->redirectRoute('projects.tasks.edit', ['project' => $this->projectId, 'task' => $linked->id], navigate: true);
    }

    private function findProject(int $projectId): Project
    {
        return Project::query()->accessibleTo(auth()->user())->findOrFail($projectId);
    }
};
?>

@php
    $openBlockers = $this->blockedBy->reject(fn ($blocker) => $blocker->status->is_complete);
@endphp

<section @class(['mt-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft' => ! $modal, 'mt-6 rounded-2xl border border-slate-200 bg-white p-5' => $modal]) aria-labelledby="dependencies-heading-{{ $taskId }}">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="dependencies-heading-{{ $taskId }}" class="text-lg font-semibold text-slate-900">Dependencies</h2>
        @if ($openBlockers->isNotEmpty())
            <p class="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">Waiting on {{ $openBlockers->count() }} {{ \Illuminate\Support\Str::plural('task', $openBlockers->count()) }}</p>
        @elseif ($this->blockedBy->isNotEmpty())
            <p class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">Ready to go: every blocker is done</p>
        @endif
    </div>

    @if ($feedback)
        <p role="alert" class="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ $feedback }}</p>
    @endif

    <div @class(["mt-4 grid gap-6", "sm:grid-cols-2" => ! $modal])>
        <div>
            <h3 class="text-sm font-semibold text-slate-700">Blocked by</h3>
            <ul class="mt-2 space-y-1.5">
                @forelse ($this->blockedBy as $blocker)
                    <li wire:key="blocked-by-{{ $blocker->id }}" class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2">
                        <span @class(['h-2 w-2 shrink-0 rounded-full', 'bg-emerald-500' => $blocker->status->is_complete, 'bg-amber-500' => ! $blocker->status->is_complete]) aria-hidden="true"></span>
                        <span class="shrink-0 font-mono text-[11px] text-slate-500">{{ $blocker->issueKey($this->project) }}</span>
                        <button type="button" wire:click="openTask({{ $blocker->id }})" @class(['min-w-0 flex-1 truncate text-left text-sm font-medium hover:text-indigo-700 focus:outline-none focus-visible:underline', 'text-slate-400 line-through' => $blocker->status->is_complete, 'text-slate-900' => ! $blocker->status->is_complete])>{{ $blocker->title }}</button>
                        @if (! $blocker->status->is_complete && $blocker->pivot?->created_at)
                            <span title="Linked {{ $blocker->pivot->created_at->toDayDateTimeString() }}" @class(['shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium', 'bg-red-50 text-red-700' => $blocker->pivot->created_at->lt(now()->subDays(3)), 'bg-slate-100 text-slate-600' => ! $blocker->pivot->created_at->lt(now()->subDays(3))])>{{ $blocker->pivot->created_at->gt(now()->subMinute()) ? 'waiting since just now' : 'waiting '.$blocker->pivot->created_at->diffForHumans(null, true) }}</span>
                        @endif
                        <span class="sr-only">{{ $blocker->status->is_complete ? 'done' : 'not done yet' }}</span>
                        @if ($this->canEdit)
                            <button type="button" wire:click="removeBlocker({{ $blocker->id }})" aria-label="Remove the link to {{ $blocker->title }}" class="shrink-0 rounded-full px-2 text-slate-400 hover:bg-slate-100 hover:text-red-600">×</button>
                        @endif
                    </li>
                @empty
                    <li class="text-sm text-slate-500">Nothing is blocking this task.</li>
                @endforelse
            </ul>

            @if ($this->canEdit)
                <div class="relative mt-3">
                    <label for="dependency-search-{{ $taskId }}" class="sr-only">Find a task that blocks this one</label>
                    <input id="dependency-search-{{ $taskId }}" type="search" wire:model.live.debounce.250ms="search" autocomplete="off" placeholder="Add a blocker: search by title or {{ $this->project->key }}-12" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none placeholder:text-slate-400 focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10">
                    @if (trim($search) !== '')
                        <ul class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 shadow-lift" role="listbox" aria-label="Matching tasks">
                            @forelse ($this->candidates as $candidate)
                                <li wire:key="dependency-candidate-{{ $candidate->id }}">
                                    <button type="button" wire:click="addBlocker({{ $candidate->id }})" role="option" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm hover:bg-slate-100 focus:bg-slate-100 focus:outline-none">
                                        <span class="shrink-0 font-mono text-[11px] text-slate-500">{{ $candidate->issueKey($this->project) }}</span>
                                        <span class="min-w-0 flex-1 truncate text-slate-900">{{ $candidate->title }}</span>
                                        <span class="shrink-0 text-xs text-slate-500">{{ $candidate->status->name }}</span>
                                    </button>
                                </li>
                            @empty
                                <li class="px-3 py-2 text-sm text-slate-500">No matching tasks in this project.</li>
                            @endforelse
                        </ul>
                    @endif
                </div>
            @endif
        </div>

        <div>
            <h3 class="text-sm font-semibold text-slate-700">Blocking</h3>
            <ul class="mt-2 space-y-1.5">
                @forelse ($this->blocking as $waiting)
                    <li wire:key="blocking-{{ $waiting->id }}" class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2">
                        <span class="shrink-0 font-mono text-[11px] text-slate-500">{{ $waiting->issueKey($this->project) }}</span>
                        <button type="button" wire:click="openTask({{ $waiting->id }})" class="min-w-0 flex-1 truncate text-left text-sm font-medium text-slate-900 hover:text-indigo-700 focus:outline-none focus-visible:underline">{{ $waiting->title }}</button>
                        @if ($waiting->assignee)
                            <span class="shrink-0 text-xs text-slate-500">{{ $waiting->assignee->name }}</span>
                        @endif
                    </li>
                @empty
                    <li class="text-sm text-slate-500">No tasks are waiting on this one.</li>
                @endforelse
            </ul>
        </div>
    </div>
</section>
