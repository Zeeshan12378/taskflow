<?php

use App\Models\Project;
use App\Models\Task;
use App\Support\RichText;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Comments and the activity timeline for one task, shown under the task form.
 */
new class extends Component
{
    #[Locked]
    public int $projectId;

    #[Locked]
    public int $taskId;

    public string $commentBody = '';

    public function mount(int $projectId, int $taskId): void
    {
        $task = Project::query()->accessibleTo(auth()->user())->findOrFail($projectId)->tasks()->findOrFail($taskId);
        $this->authorize('view', $task);
        $this->projectId = $projectId;
        $this->taskId = $task->id;
    }

    #[Computed]
    public function task(): Task
    {
        return Project::query()->accessibleTo(auth()->user())->findOrFail($this->projectId)->tasks()->findOrFail($this->taskId);
    }

    #[Computed]
    public function comments(): Collection
    {
        return $this->task->comments()->with('user')->latest()->limit(50)->get()->reverse()->values();
    }

    #[Computed]
    public function activities(): Collection
    {
        return $this->task->activities()->with('actor')->latest()->latest('id')->limit(50)->get();
    }

    /**
     * The task form dispatches this after it changes the task, so the timeline shows the change.
     */
    #[On('task-modal-refresh')]
    public function refreshActivity(): void
    {
        unset($this->task, $this->activities);
    }

    public function addComment(): void
    {
        $task = $this->task;
        $this->authorize('comment', $task);

        $this->commentBody = RichText::sanitize($this->commentBody);

        if (RichText::isEmpty($this->commentBody)) {
            $this->addError('commentBody', 'Write a comment before posting.');

            return;
        }

        $validated = $this->validate([
            'commentBody' => ['required', 'string', 'max:20000'],
        ]);

        if (mb_strlen(RichText::plainText($validated['commentBody'])) > 5000) {
            $this->addError('commentBody', 'The comment may not be greater than 5000 characters.');

            return;
        }

        DB::transaction(function () use ($task, $validated): void {
            $comment = $task->comments()->create([
                'user_id' => auth()->id(),
                'body' => $validated['commentBody'],
            ]);
            $task->recordActivity('commented', ['comment_id' => $comment->id]);
        });

        $this->reset('commentBody');
        $this->resetValidation('commentBody');
        unset($this->comments, $this->activities);
    }
};
?>

<div>
        <section class="mt-6 grid gap-6 lg:grid-cols-2" aria-label="Task discussion and history">
            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-lg font-semibold text-slate-900 dark:text-white">Comments</h2>
                <form wire:submit="addComment" class="mt-4">
                    <x-rich-text-editor model="commentBody" :value="$commentBody" id="commentBody" label="Add a comment" placeholder="Add context or a question..." min-height="6rem" />
                    @error('commentBody') <p id="comment-body-error" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                    <div class="mt-3 flex justify-end"><button type="submit" wire:loading.attr="disabled" wire:target="addComment" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-60"><span wire:loading.remove wire:target="addComment">Comment</span><span wire:loading wire:target="addComment">Posting...</span></button></div>
                </form>
                <ol class="mt-5 space-y-4">
                    @forelse ($this->comments as $comment)
                        <li wire:key="task-comment-{{ $comment->id }}" class="border-t border-slate-100 pt-4 dark:border-slate-800">
                            <div class="flex items-baseline justify-between gap-3"><p class="text-sm font-semibold text-slate-900 dark:text-white">{{ $comment->user?->name ?? 'Former member' }}</p><time class="shrink-0 text-xs text-slate-500 dark:text-slate-400" datetime="{{ $comment->created_at->toIso8601String() }}">{{ $comment->created_at->diffForHumans() }}</time></div>
                            <div class="rich-text-output mt-2 break-words text-sm leading-6 text-slate-700 dark:text-slate-300">{!! \App\Support\RichText::sanitize($comment->body) !!}</div>
                        </li>
                    @empty
                        <li class="border-t border-slate-100 pt-4 text-sm text-slate-500 dark:border-slate-800 dark:text-slate-400">No comments yet.</li>
                    @endforelse
                </ol>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-lg font-semibold text-slate-900 dark:text-white">Activity</h2>
                <ol class="mt-4 space-y-4">
                    @forelse ($this->activities as $activity)
                        <li wire:key="task-activity-{{ $activity->id }}" class="flex gap-3 border-l border-slate-200 pl-4 dark:border-slate-700">
                            <div class="min-w-0"><p class="text-sm text-slate-700 dark:text-slate-300"><span class="font-semibold text-slate-900 dark:text-white">{{ $activity->actor?->name ?? 'System' }}</span> {{ $activity->summary() }}</p><time class="mt-1 block text-xs text-slate-500 dark:text-slate-400" datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->diffForHumans() }}</time></div>
                        </li>
                    @empty
                        <li class="text-sm text-slate-500 dark:text-slate-400">No activity yet.</li>
                    @endforelse
                </ol>
            </div>
        </section>
</div>
