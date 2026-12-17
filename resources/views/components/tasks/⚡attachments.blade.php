<?php

use App\Http\Controllers\UploadTaskAttachment;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Images attached to a task: drop, paste or pick files, see them as a grid and
 * open them full size. Files are sent to UploadTaskAttachment one at a time.
 */
new class extends Component
{
    #[Locked]
    public int $projectId;

    #[Locked]
    public int $taskId;

    #[Locked]
    public bool $modal = false;

    public function mount(int $projectId, int $taskId, bool $modal = false): void
    {
        $task = $this->findTask($projectId, $taskId);
        $this->authorize('view', $task);
        $this->projectId = $projectId;
        $this->taskId = $task->id;
        $this->modal = $modal;
    }

    #[Computed]
    public function task(): Task
    {
        return $this->findTask($this->projectId, $this->taskId);
    }

    /**
     * @return Collection<int, \App\Models\TaskAttachment>
     */
    #[Computed]
    public function attachments(): Collection
    {
        return $this->task->attachments()->with('user:id,name')->get();
    }

    #[Computed]
    public function canEdit(): bool
    {
        return auth()->user()->can('update', $this->task);
    }

    /**
     * Called by the upload script after each image is saved.
     */
    public function uploaded(): void
    {
        unset($this->attachments);
        $this->dispatch('task-modal-refresh');
    }

    public function removeAttachment(int $attachmentId): void
    {
        $task = $this->task;
        $this->authorize('update', $task);
        $attachment = $task->attachments()->findOrFail($attachmentId);
        $name = $attachment->original_name;
        $attachment->delete();
        $task->recordActivity('detached', ['attachments' => ['from' => $name]]);

        unset($this->attachments);
        $this->dispatch('task-modal-refresh');
    }

    private function findTask(int $projectId, int $taskId): Task
    {
        return Project::query()->accessibleTo(auth()->user())->findOrFail($projectId)->tasks()->findOrFail($taskId);
    }
};
?>

@php
    $attachments = $this->attachments;
    $images = $attachments->map(fn ($attachment) => [
        'id' => $attachment->id,
        'url' => route('attachments.show', $attachment),
        'download' => route('attachments.show', ['attachment' => $attachment, 'download' => 1]),
        'name' => $attachment->original_name,
        'meta' => $attachment->readableSize().' · '.($attachment->user?->name ?? 'Someone').' · '.$attachment->created_at->diffForHumans(),
    ])->values();
    $remaining = UploadTaskAttachment::MAX_PER_TASK - $attachments->count();
@endphp

<section
    @class(['mt-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft' => ! $modal, 'mt-6 rounded-2xl border border-slate-200 bg-white p-5' => $modal])
    aria-labelledby="attachments-heading-{{ $taskId }}"
    data-images="{{ $images->toJson() }}"
    data-remaining="{{ $remaining }}"
    x-data="{
        get images() { return JSON.parse(this.$root.dataset.images); },
        canEdit: @js($this->canEdit),
        endpoint: @js(route('projects.tasks.attachments.store', ['project' => $projectId, 'task' => $taskId])),
        token: @js(csrf_token()),
        dragging: false,
        uploads: [],
        errors: [],
        open: null,
        async shrink(file) {
            if (file.type === 'image/gif' || file.size < 1500000 || typeof createImageBitmap !== 'function') {
                return file;
            }
            try {
                const bitmap = await createImageBitmap(file);
                const scale = Math.min(1, 2400 / Math.max(bitmap.width, bitmap.height));
                const canvas = document.createElement('canvas');
                canvas.width = Math.round(bitmap.width * scale);
                canvas.height = Math.round(bitmap.height * scale);
                canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/webp', 0.85));
                if (blob && blob.size < file.size) {
                    return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.webp', { type: 'image/webp' });
                }
            } catch (error) {}
            return file;
        },
        send(file, entry) {
            return new Promise((resolve) => {
                const body = new FormData();
                body.append('image', file, file.name);
                const request = new XMLHttpRequest();
                request.open('POST', this.endpoint);
                request.setRequestHeader('X-CSRF-TOKEN', this.token);
                request.setRequestHeader('Accept', 'application/json');
                request.upload.onprogress = (event) => { if (event.lengthComputable) { entry.progress = Math.round(event.loaded / event.total * 100); } };
                request.onload = () => {
                    if (request.status >= 200 && request.status < 300) { resolve(true); return; }
                    let message = 'The image could not be uploaded.';
                    try {
                        const data = JSON.parse(request.responseText);
                        message = data.errors?.image?.[0] ?? data.message ?? message;
                    } catch (error) {
                        if (request.status === 413) { message = 'That image is too large. Images can be up to 4 MB.'; }
                    }
                    this.errors.push(file.name + ': ' + message);
                    resolve(false);
                };
                request.onerror = () => { this.errors.push(file.name + ': the connection dropped. Try again.'); resolve(false); };
                request.send(body);
            });
        },
        async add(fileList) {
            if (! this.canEdit) { return; }
            this.errors = [];
            const files = Array.from(fileList).filter((file) => {
                if (file.type.startsWith('image/') && file.type !== 'image/svg+xml') { return true; }
                this.errors.push(file.name + ': only images can be attached (JPG, PNG, GIF or WebP).');
                return false;
            });
            const remaining = Math.max(Number(this.$root.dataset.remaining) - this.uploads.length, 0);
            if (files.length > remaining) {
                this.errors.push('This task can take ' + remaining + ' more image' + (remaining === 1 ? '' : 's') + '.');
                files.splice(remaining);
            }
            for (const original of files) {
                const entry = { name: original.name, progress: 0 };
                this.uploads.push(entry);
                const file = await this.shrink(original);
                await this.send(file, entry);
                this.uploads.splice(this.uploads.indexOf(entry), 1);
            }
            if (files.length) { await $wire.uploaded(); }
        },
        pasted(event) {
            if (! this.canEdit) { return; }
            const files = Array.from(event.clipboardData?.files ?? []).filter((file) => file.type.startsWith('image/'));
            if (files.length) { event.preventDefault(); this.add(files); }
        },
        step(direction) {
            if (this.open === null || ! this.images.length) { return; }
            this.open = (this.open + direction + this.images.length) % this.images.length;
        },
    }"
    x-on:paste.window="pasted($event)"
    x-on:dragover.prevent="if (canEdit) dragging = true"
    x-on:dragleave.self="dragging = false"
    x-on:drop.prevent="dragging = false; add($event.dataTransfer.files)"
    x-bind:class="dragging && 'ring-4 ring-indigo-600/20 border-indigo-400'"
>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="attachments-heading-{{ $taskId }}" class="font-display text-lg font-bold text-slate-900">Images</h2>
        @if ($attachments->isNotEmpty())
            <p class="text-sm text-slate-500">{{ $attachments->count() }} attached</p>
        @endif
    </div>

    @if ($attachments->isNotEmpty())
        <ul class="mt-4 grid grid-cols-3 gap-3 sm:grid-cols-4">
            @foreach ($images as $index => $image)
                <li wire:key="attachment-{{ $image['id'] }}" class="group relative">
                    <button type="button" x-on:click="open = {{ $index }}" class="block aspect-square w-full overflow-hidden rounded-xl border border-slate-200 bg-slate-50 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-600/30">
                        <img src="{{ $image['url'] }}" alt="{{ $image['name'] }}" loading="lazy" class="h-full w-full object-cover transition duration-300 ease-spring group-hover:scale-105">
                    </button>
                    @if ($this->canEdit)
                        <button type="button" wire:click="removeAttachment({{ $image['id'] }})" wire:confirm="Remove {{ $image['name'] }} from this task?" aria-label="Remove {{ $image['name'] }}" class="absolute right-1.5 top-1.5 hidden h-7 w-7 items-center justify-center rounded-full bg-white/90 text-slate-600 shadow-soft hover:text-red-600 focus:flex focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 group-hover:flex">×</button>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    <template x-for="upload in uploads" :key="upload.name">
        <div class="mt-3 flex items-center gap-3 text-sm text-slate-600">
            <span class="min-w-0 flex-1 truncate" x-text="'Uploading ' + upload.name"></span>
            <span class="h-1.5 w-24 overflow-hidden rounded-full bg-slate-100"><span class="block h-full rounded-full bg-indigo-600 transition-all" x-bind:style="'width: ' + upload.progress + '%'"></span></span>
        </div>
    </template>

    <template x-for="error in errors" :key="error">
        <p role="alert" class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800" x-text="error"></p>
    </template>

    @if ($this->canEdit)
        <label class="mt-4 flex cursor-pointer flex-col items-center justify-center gap-1 rounded-2xl border-2 border-dashed border-slate-200 px-4 py-5 text-center hover:border-indigo-400 hover:bg-indigo-50/40 focus-within:border-indigo-600">
            <span class="text-sm font-semibold text-slate-800">Drop images here, paste a screenshot, or <span class="text-indigo-700 underline">browse</span></span>
            <span class="text-xs text-slate-500">JPG, PNG, GIF or WebP. Large photos are shrunk before upload. Up to {{ UploadTaskAttachment::MAX_PER_TASK }} per task.</span>
            <input type="file" accept="image/jpeg,image/png,image/gif,image/webp" multiple class="sr-only" x-on:change="add($event.target.files); $event.target.value = ''">
        </label>
    @elseif ($attachments->isEmpty())
        <p class="mt-3 text-sm text-slate-500">No images on this task yet.</p>
    @endif

    <template x-teleport="body">
        <div x-show="open !== null" x-cloak x-transition.opacity x-trap.noscroll="open !== null" x-on:keydown.escape.window="open = null" x-on:keydown.arrow-right.window="step(1)" x-on:keydown.arrow-left.window="step(-1)" role="dialog" aria-modal="true" aria-label="Image preview" class="fixed inset-0 z-[70] flex flex-col bg-slate-950/90 p-4 sm:p-8" x-on:click.self="open = null">
            <template x-if="open !== null && images[open]">
                <div class="flex min-h-0 flex-1 flex-col gap-3" x-on:click.self="open = null">
                    <div class="flex items-center justify-between gap-3 text-white">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold" x-text="images[open].name"></p>
                            <p class="text-xs text-white/60" x-text="images[open].meta"></p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <a x-bind:href="images[open].download" class="rounded-full bg-white/10 px-3 py-1.5 text-sm font-semibold hover:bg-white/20">Download</a>
                            <button type="button" x-on:click="open = null" aria-label="Close preview" class="flex h-9 w-9 items-center justify-center rounded-full bg-white/10 text-lg hover:bg-white/20">×</button>
                        </div>
                    </div>
                    <div class="relative flex min-h-0 flex-1 items-center justify-center" x-on:click.self="open = null">
                        <img x-bind:src="images[open].url" x-bind:alt="images[open].name" class="max-h-full max-w-full rounded-xl object-contain shadow-lift">
                        <template x-if="images.length > 1">
                            <div>
                                <button type="button" x-on:click="step(-1)" aria-label="Previous image" class="absolute left-0 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-xl text-white hover:bg-white/20">‹</button>
                                <button type="button" x-on:click="step(1)" aria-label="Next image" class="absolute right-0 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-xl text-white hover:bg-white/20">›</button>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>
    </template>
</section>
