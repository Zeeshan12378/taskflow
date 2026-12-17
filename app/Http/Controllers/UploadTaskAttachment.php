<?php

namespace App\Http\Controllers;

use App\Actions\Attachments\StoreTaskAttachment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * Receives one image from the task's attachment area. Uploads go straight to
 * this endpoint (not a Livewire temporary file) because app instances on
 * Vercel do not share a disk: the file is stored in the same request.
 */
class UploadTaskAttachment extends Controller
{
    public const MAX_PER_TASK = 20;

    public const MAX_KILOBYTES = 4096;

    public function __invoke(Request $request, StoreTaskAttachment $storeAttachment, int $project, int $task): JsonResponse
    {
        $taskModel = $this->findTask($request, $project, $task);
        Gate::authorize('update', $taskModel);

        $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:'.self::MAX_KILOBYTES],
        ], [
            'image.image' => 'Only images can be attached (JPG, PNG, GIF or WebP).',
            'image.mimes' => 'Only images can be attached (JPG, PNG, GIF or WebP).',
            'image.max' => 'Images can be up to 4 MB.',
            'image.uploaded' => 'The image could not be uploaded. Images can be up to 4 MB.',
        ]);

        if ($taskModel->attachments()->count() >= self::MAX_PER_TASK) {
            return response()->json(['message' => 'A task can hold up to '.self::MAX_PER_TASK.' images. Remove one to add another.'], 422);
        }

        /** @var User $uploader */
        $uploader = $request->user();
        /** @var UploadedFile $image */
        $image = $request->file('image');
        $attachment = $storeAttachment->handle($taskModel, $uploader, $image);

        return response()->json([
            'id' => $attachment->id,
            'url' => route('attachments.show', $attachment),
        ], 201);
    }

    private function findTask(Request $request, int $projectId, int $taskId): Task
    {
        /** @var User $user */
        $user = $request->user();

        return Project::query()->accessibleTo($user)->findOrFail($projectId)->tasks()->findOrFail($taskId);
    }
}
