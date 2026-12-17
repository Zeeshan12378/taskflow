<?php

namespace App\Actions\Attachments;

use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Saves an uploaded image to the attachments disk and records it on the task.
 */
class StoreTaskAttachment
{
    public function handle(Task $task, User $uploader, UploadedFile $file): TaskAttachment
    {
        $disk = (string) config('filesystems.attachments_disk');
        $extension = strtolower($file->guessExtension() ?? $file->getClientOriginalExtension());
        $path = $file->storeAs(
            "task-attachments/{$task->project_id}/{$task->id}",
            Str::uuid()->toString().'.'.$extension,
            ['disk' => $disk, 'visibility' => 'private'],
        );

        abort_if($path === false, 500, 'The image could not be saved.');

        $attachment = $task->attachments()->create([
            'user_id' => $uploader->id,
            'disk' => $disk,
            'path' => $path,
            'original_name' => Str::limit(trim($file->getClientOriginalName()) ?: 'image.'.$extension, 200, ''),
            'mime_type' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
        ]);

        $task->recordActivity('attached', ['attachments' => ['to' => $attachment->original_name]]);

        return $attachment;
    }
}
