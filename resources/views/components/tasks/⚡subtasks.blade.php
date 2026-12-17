<?php

use App\Actions\Tasks\MoveTaskToStatus;
use App\Enums\StatusCategory;
use App\Enums\StatusTransitionBlocker;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The subtask list under a task: add, tick off and open subtasks, nested up to Task::MAX_DEPTH levels.
 */
new class extends Component
{
    #[Locked]
    public int $projectId;

    #[Locked]
    public int $taskId;

    /**
     * Inside the board or My Tasks modal, subtasks open in the same modal.
     */
    #[Locked]
    public bool $modal = false;

    public string $newSubtaskTitle = '';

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
    public function task(): Task
    {
        return $this->findProject($this->projectId)->tasks()->findOrFail($this->taskId);
    }

    #[Computed]
    public function project(): Project
    {
        return $this->findProject($this->projectId);
    }

    /**
     * @return Collection<int, Task>
     */
    #[Computed]
    public function subtasks(): Collection
    {
        return $this->task->subtasks()
            ->with(['status', 'assignee:id,name'])
            ->withCount([
                'subtasks',
                'subtasks as completed_subtasks_count' => fn (Builder $query) => $query->whereHas('status', fn (Builder $status) => $status->where('is_complete', true)),
            ])
            ->get();
    }

    #[Computed]
    public function canEdit(): bool
    {
        return auth()->user()->can('update', $this->task);
    }

    #[Computed]
    public function canAddSubtasks(): bool
    {
        return $this->canEdit && $this->task->canHaveSubtasks();
    }

    public function addSubtask(): void
    {
        $parent = $this->task;
        $this->authorize('create', [Task::class, $this->project]);
        abort_unless($parent->canHaveSubtasks(), 422);

        $this->newSubtaskTitle = trim($this->newSubtaskTitle);
        $validated = $this->validate([
            'newSubtaskTitle' => ['required', 'string', 'max:180'],
        ], [], ['newSubtaskTitle' => 'subtask title']);

        $status = $this->statusIn(StatusCategory::Todo) ?? $this->project->statuses()->firstOrFail();

        DB::transaction(fn () => $this->project->tasks()->create([
            'parent_id' => $parent->id,
            'user_id' => auth()->id(),
            'project_status_id' => $status->id,
            'cycle_id' => $parent->cycle_id,
            'title' => $validated['newSubtaskTitle'],
            'type' => 'task',
            'priority' => 'medium',
        ]));

        $this->reset('newSubtaskTitle', 'feedback');
        $this->resetValidation('newSubtaskTitle');
        unset($this->subtasks);
        $this->dispatch('task-modal-refresh');
    }

    /**
     * Ticks a subtask off into the first done column, or back into the first to-do column.
     */
    public function toggleSubtask(int $subtaskId, MoveTaskToStatus $moveTask): void
    {
        $subtask = $this->task->subtasks()->with('status')->findOrFail($subtaskId);
        $this->authorize('update', $subtask);

        $target = $subtask->status->is_complete
            ? $this->statusIn(StatusCategory::Todo) ?? $this->project->statuses()->where('is_complete', false)->first()
            : $this->statusIn(StatusCategory::Done) ?? $this->project->statuses()->where('is_complete', true)->first();

        if ($target === null) {
            $this->feedback = 'This project has no column to move the subtask into.';

            return;
        }

        $blocker = $moveTask->handle($subtask, $target);
        $this->feedback = match ($blocker) {
            null => null,
            StatusTransitionBlocker::ReviewerRequired => 'Assign a reviewer to this subtask before moving it to '.$target->name.'.',
            StatusTransitionBlocker::BlockedReasonRequired => 'Add a blocked reason to this subtask before moving it to '.$target->name.'.',
        };

        unset($this->subtasks);
        $this->dispatch('task-modal-refresh');
    }

    public function openSubtask(int $subtaskId): void
    {
        $subtask = $this->task->subtasks()->findOrFail($subtaskId);
        $this->authorize('view', $subtask);

        if ($this->modal) {
            $this->dispatch('task-modal-open', taskId: $subtask->id);

            return;
        }

        $this->redirectRoute('projects.tasks.edit', ['project' => $this->projectId, 'task' => $subtask->id], navigate: true);
    }

    private function statusIn(StatusCategory $category): ?ProjectStatus
    {
        return $this->project->statuses()->where('category', $category->value)->first();
    }

    private function findProject(int $projectId): Project
    {
        return Project::query()->accessibleTo(auth()->user())->findOrFail($projectId);
    }
};
?>

@php
    $subtasks = $this->subtasks;
    $completedCount = $subtasks->filter(fn ($subtask) => $subtask->status->is_complete)->count();
    $progress = $subtasks->isEmpty() ? 0 : (int) round($completedCount / $subtasks->count() * 100);
@endphp

<section @class(['mt-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900', 'mx-5 sm:mx-8' => $modal]) aria-labelledby="subtasks-heading-{{ $taskId }}">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="subtasks-heading-{{ $taskId }}" class="text-lg font-semibold text-slate-900 dark:text-white">Subtasks</h2>
        @if ($subtasks->isNotEmpty())
            <p class="text-sm text-slate-500 dark:text-slate-400">{{ $completedCount }} of {{ $subtasks->count() }} done</p>
        @endif
    </div>

    @if ($subtasks->isNotEmpty())
        <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800" role="progressbar" aria-label="Subtask progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress }}">
            <div class="h-full rounded-full bg-emerald-500 transition-all duration-300" style="width: {{ $progress }}%"></div>
        </div>
    @endif

    @if ($feedback)
        <p role="alert" class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300">{{ $feedback }}</p>
    @endif

    <ul class="mt-4 divide-y divide-slate-100 dark:divide-slate-800">
        @forelse ($subtasks as $subtask)
            <li wire:key="subtask-{{ $subtask->id }}" class="flex items-center gap-3 py-2.5">
                <input
                    type="checkbox"
                    @checked($subtask->status->is_complete)
                    @disabled(! $this->canEdit)
                    wire:click="toggleSubtask({{ $subtask->id }})"
                    wire:loading.attr="disabled"
                    wire:target="toggleSubtask"
                    aria-label="Mark {{ $subtask->title }} as {{ $subtask->status->is_complete ? 'not done' : 'done' }}"
                    class="h-4 w-4 shrink-0 rounded border-slate-300 text-emerald-600 focus:ring-emerald-600 disabled:opacity-50 dark:border-slate-600 dark:bg-slate-950"
                >
                <span class="shrink-0 font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ $subtask->issueKey($this->project) }}</span>
                <button type="button" wire:click="openSubtask({{ $subtask->id }})" @class([
                    'min-w-0 flex-1 truncate text-left text-sm font-medium hover:text-indigo-700 focus:outline-none focus-visible:underline dark:hover:text-indigo-300',
                    'text-slate-400 line-through dark:text-slate-500' => $subtask->status->is_complete,
                    'text-slate-900 dark:text-white' => ! $subtask->status->is_complete,
                ])>{{ $subtask->title }}</button>
                @if ($subtask->subtasks_count > 0)
                    <span title="Nested subtasks done" class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $subtask->completed_subtasks_count }}/{{ $subtask->subtasks_count }}</span>
                @endif
                <span class="hidden shrink-0 text-xs text-slate-500 sm:inline dark:text-slate-400">{{ $subtask->status->name }}</span>
                @if ($subtask->assignee)
                    <span title="Assigned to {{ $subtask->assignee->name }}" class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-[10px] font-bold text-indigo-700 dark:bg-indigo-400/20 dark:text-indigo-200">{{ strtoupper(substr($subtask->assignee->name, 0, 1)) }}</span>
                @endif
            </li>
        @empty
            <li class="py-2 text-sm text-slate-500 dark:text-slate-400">No subtasks yet. Break this task into smaller steps that teammates can pick up.</li>
        @endforelse
    </ul>

    @if ($this->canAddSubtasks)
        <form wire:submit="addSubtask" class="mt-3 flex gap-2">
            <label for="new-subtask-{{ $taskId }}" class="sr-only">New subtask title</label>
            <input id="new-subtask-{{ $taskId }}" type="text" wire:model="newSubtaskTitle" maxlength="180" placeholder="Add a subtask and press Enter" class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none placeholder:text-slate-400 focus:border-indigo-600 focus:ring-4 focus:ring-indigo-600/10 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            <button type="submit" wire:loading.attr="disabled" wire:target="addSubtask" class="shrink-0 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-60">Add</button>
        </form>
        @error('newSubtaskTitle') <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
    @elseif ($this->canEdit)
        <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">Subtasks can be nested {{ \App\Models\Task::MAX_DEPTH }} levels deep. Open the parent task to add more steps.</p>
    @endif
</section>
