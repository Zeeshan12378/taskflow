<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskNotification;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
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

    /**
     * True inside the task modal, where comments and activity share one side panel.
     */
    #[Locked]
    public bool $panel = false;

    public function mount(int $projectId, int $taskId, bool $panel = false): void
    {
        $this->panel = $panel;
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

        $mentioned = $this->mentionedMembers($task, RichText::plainText($validated['commentBody']));

        DB::transaction(function () use ($task, $validated, $mentioned): void {
            $comment = $task->comments()->create([
                'user_id' => auth()->id(),
                'body' => $validated['commentBody'],
            ]);
            $task->recordActivity('commented', ['comment_id' => $comment->id, 'mentioned_ids' => $mentioned->modelKeys()]);
            // Commenting on a task means you want to hear the replies.
            $task->watchers()->syncWithoutDetaching([auth()->id()]);
        });

        $projectName = $task->project()->value('name') ?? 'Project';

        foreach ($mentioned as $member) {
            $member->notify(new TaskNotification(
                kind: 'mentioned',
                taskId: $task->id,
                projectId: $task->project_id,
                taskTitle: $task->title,
                projectName: $projectName,
                actorId: (int) auth()->id(),
                actorName: auth()->user()->name,
            ));
        }

        $this->reset('commentBody');
        $this->resetValidation('commentBody');
        unset($this->comments, $this->activities);
        $this->dispatch('task-watchers-changed');
    }

    /**
     * Members named as "@Full Name" (or "@FirstName" when only one member has it) in a comment, except the author.
     *
     * @return EloquentCollection<int, User>
     */
    private function mentionedMembers(Task $task, string $text): EloquentCollection
    {
        if (! str_contains($text, '@')) {
            return new EloquentCollection;
        }

        $members = $task->project->accessibleMembers()->reject(fn (User $member): bool => $member->id === auth()->id());
        $haystack = mb_strtolower($text);
        $firstNameCounts = $members->countBy(fn (User $member): string => mb_strtolower(strtok($member->name, ' ') ?: $member->name));

        return new EloquentCollection($members->filter(function (User $member) use ($haystack, $firstNameCounts): bool {
            $fullName = mb_strtolower($member->name);
            $firstName = mb_strtolower(strtok($member->name, ' ') ?: $member->name);

            return str_contains($haystack, '@'.$fullName)
                || ($firstNameCounts->get($firstName) === 1 && preg_match('/@'.preg_quote($firstName, '/').'(?![\p{L}\p{N}])/u', $haystack) === 1);
        })->values()->all());
    }

    /**
     * Names offered by the @ picker in the comment box.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function mentionableNames(): array
    {
        return $this->task->project->accessibleMembers()
            ->reject(fn (User $member): bool => $member->id === auth()->id())
            ->pluck('name')
            ->values()
            ->all();
    }
};
?>

<div>
    @if ($panel)
        <section x-data="{ tab: 'comments' }" class="flex flex-col rounded-3xl bg-slate-100 p-3" aria-label="Task discussion and history">
            <div class="flex gap-1 rounded-full bg-white/70 p-1 text-sm font-semibold" role="tablist">
                <button type="button" role="tab" x-on:click="tab = 'comments'" x-bind:aria-selected="tab === 'comments'" x-bind:class="tab === 'comments' ? 'bg-white text-slate-900 shadow-soft' : 'text-slate-500 hover:text-slate-800'" class="flex-1 rounded-full px-3 py-1.5 transition">Comments · {{ $this->comments->count() }}</button>
                <button type="button" role="tab" x-on:click="tab = 'activity'" x-bind:aria-selected="tab === 'activity'" x-bind:class="tab === 'activity' ? 'bg-white text-slate-900 shadow-soft' : 'text-slate-500 hover:text-slate-800'" class="flex-1 rounded-full px-3 py-1.5 transition">All activity</button>
            </div>

            <ol x-show="tab === 'comments'" class="mt-3 max-h-[28rem] space-y-3 overflow-y-auto px-1" aria-label="Comments">
                @forelse ($this->comments as $comment)
                    @php($isMine = $comment->user_id === auth()->id())
                    <li wire:key="task-panel-comment-{{ $comment->id }}" @class(['flex items-start gap-2', 'flex-row-reverse' => $isMine])>
                        <span class="mt-1 inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-xs font-bold text-indigo-800" aria-hidden="true">{{ mb_strtoupper(mb_substr($comment->user?->name ?? '?', 0, 1)) }}</span>
                        <div @class(['min-w-0 max-w-[85%] rounded-2xl px-3.5 py-2.5 shadow-soft', 'rounded-tr-md bg-indigo-600 text-white' => $isMine, 'rounded-tl-md bg-white text-slate-700' => ! $isMine])>
                            <p @class(['text-xs font-semibold', 'text-white/80' => $isMine, 'text-slate-900' => ! $isMine])>{{ $comment->user?->name ?? 'Former member' }} <time class="ml-1 font-normal opacity-70" datetime="{{ $comment->created_at->toIso8601String() }}">{{ $comment->created_at->diffForHumans(short: true) }}</time></p>
                            <div class="rich-text-output mt-1 break-words text-sm leading-6">{!! \App\Support\RichText::sanitize($comment->body) !!}</div>
                        </div>
                    </li>
                @empty
                    <li class="rounded-2xl bg-white/70 px-4 py-6 text-center text-sm text-slate-500">No comments yet. Start the conversation below.</li>
                @endforelse
            </ol>

            <ol x-show="tab === 'activity'" x-cloak class="mt-3 max-h-[28rem] space-y-3 overflow-y-auto px-2" aria-label="Activity">
                @forelse ($this->activities as $activity)
                    <li wire:key="task-panel-activity-{{ $activity->id }}" class="flex gap-3">
                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-indigo-500" aria-hidden="true"></span>
                        <div class="min-w-0"><p class="text-sm text-slate-700"><span class="font-semibold text-slate-900">{{ $activity->actor?->name ?? 'System' }}</span> {{ $activity->summary() }}</p><time class="block text-xs text-slate-500" datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->diffForHumans() }}</time></div>
                    </li>
                @empty
                    <li class="text-sm text-slate-500">No activity yet.</li>
                @endforelse
            </ol>

            <form wire:submit="addComment" class="mt-3 rounded-2xl bg-white p-2 shadow-soft">
                <x-rich-text-editor model="commentBody" :value="$commentBody" id="commentBodyPanel" label="Add a comment" placeholder="Write a comment, type @name to mention someone" min-height="4rem" compact />
                @error('commentBody') <p class="mt-1 px-1 text-sm text-red-600">{{ $message }}</p> @enderror
                <div class="mt-2 flex items-center justify-between gap-2">
                    @if ($this->mentionableNames !== [])
                        <div x-data="{ open: false }" class="relative">
                            <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" class="rounded-full px-2.5 py-1 text-sm font-semibold text-slate-500 hover:bg-slate-100 hover:text-slate-800">@ Mention</button>
                            <ul x-show="open" x-cloak x-on:click.outside="open = false" class="absolute bottom-full left-0 z-20 mb-2 max-h-56 w-56 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-1 shadow-lift">
                                @foreach ($this->mentionableNames as $name)
                                    <li><button type="button" x-on:click="open = false; Alpine.$data(document.getElementById('commentBodyPanel')).insertNode(document.createTextNode('@' + @js($name) + '\u00a0'))" class="w-full truncate rounded-xl px-3 py-1.5 text-left text-sm text-slate-700 hover:bg-slate-100">{{ $name }}</button></li>
                                @endforeach
                            </ul>
                        </div>
                    @else
                        <span></span>
                    @endif<button type="submit" wire:loading.attr="disabled" wire:target="addComment" class="rounded-full bg-indigo-600 px-4 py-1.5 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-60"><span wire:loading.remove wire:target="addComment">Send</span><span wire:loading wire:target="addComment">Sending...</span></button></div>
            </form>
        </section>
    @else
        <section class="mt-6 grid gap-6 lg:grid-cols-2" aria-label="Task discussion and history">
            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft">
                <h2 class="text-lg font-semibold text-slate-900">Comments</h2>
                <form wire:submit="addComment" class="mt-4">
                    <x-rich-text-editor model="commentBody" :value="$commentBody" id="commentBody" label="Add a comment" placeholder="Add context or a question..." min-height="6rem" />
                    @error('commentBody') <p id="comment-body-error" class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    <div class="mt-3 flex justify-end"><button type="submit" wire:loading.attr="disabled" wire:target="addComment" class="rounded-full bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-60"><span wire:loading.remove wire:target="addComment">Comment</span><span wire:loading wire:target="addComment">Posting...</span></button></div>
                </form>
                <ol class="mt-5 space-y-4">
                    @forelse ($this->comments as $comment)
                        <li wire:key="task-comment-{{ $comment->id }}" class="border-t border-slate-100 pt-4">
                            <div class="flex items-baseline justify-between gap-3"><p class="text-sm font-semibold text-slate-900">{{ $comment->user?->name ?? 'Former member' }}</p><time class="shrink-0 text-xs text-slate-500" datetime="{{ $comment->created_at->toIso8601String() }}">{{ $comment->created_at->diffForHumans() }}</time></div>
                            <div class="rich-text-output mt-2 break-words text-sm leading-6 text-slate-700">{!! \App\Support\RichText::sanitize($comment->body) !!}</div>
                        </li>
                    @empty
                        <li class="border-t border-slate-100 pt-4 text-sm text-slate-500">No comments yet.</li>
                    @endforelse
                </ol>
            </div>

            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft">
                <h2 class="text-lg font-semibold text-slate-900">Activity</h2>
                <ol class="mt-4 space-y-4">
                    @forelse ($this->activities as $activity)
                        <li wire:key="task-activity-{{ $activity->id }}" class="flex gap-3 border-l border-slate-200 pl-4">
                            <div class="min-w-0"><p class="text-sm text-slate-700"><span class="font-semibold text-slate-900">{{ $activity->actor?->name ?? 'System' }}</span> {{ $activity->summary() }}</p><time class="mt-1 block text-xs text-slate-500" datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->diffForHumans() }}</time></div>
                        </li>
                    @empty
                        <li class="text-sm text-slate-500">No activity yet.</li>
                    @endforelse
                </ol>
            </div>
        </section>
    @endif
</div>
