<?php

namespace App\Http\Controllers;

use App\Models\TaskAttachment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves an attachment to people who can see its task. Files stay private in
 * the bucket: on S3-compatible storage the browser is sent to a short-lived
 * signed link, and local files are streamed by the app.
 */
class ShowTaskAttachment extends Controller
{
    public function __invoke(Request $request, TaskAttachment $attachment): RedirectResponse|StreamedResponse
    {
        Gate::authorize('view', $attachment->task);

        $disk = Storage::disk($attachment->disk);
        $download = $request->boolean('download');
        $disposition = ($download ? 'attachment' : 'inline').'; filename="'.addcslashes($attachment->original_name, '"\\').'"';

        if ($disk->providesTemporaryUrls() && config("filesystems.disks.{$attachment->disk}.driver") === 's3') {
            return redirect()->away($disk->temporaryUrl($attachment->path, now()->addMinutes(10), [
                'ResponseContentType' => $attachment->mime_type,
                'ResponseContentDisposition' => $disposition,
            ]));
        }

        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'Content-Disposition' => $disposition,
            'Cache-Control' => 'private, max-age=600',
        ]);
    }
}
