<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * An image attached to a task. Deleting the row also deletes the stored file.
 *
 * @property int $size
 */
class TaskAttachment extends Model
{
    protected $fillable = ['task_id', 'user_id', 'disk', 'path', 'original_name', 'mime_type', 'size'];

    protected static function booted(): void
    {
        static::deleted(function (TaskAttachment $attachment): void {
            Storage::disk($attachment->disk)->delete($attachment->path);
        });
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A short, human size such as "840 KB" or "2.4 MB".
     */
    public function readableSize(): string
    {
        if ($this->size >= 1024 * 1024) {
            return round($this->size / 1024 / 1024, 1).' MB';
        }

        return max(1, (int) round($this->size / 1024)).' KB';
    }
}
