<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, array{from?: string|null, to?: string|null}>|null $details
 */
class TaskActivity extends Model
{
    protected $fillable = ['task_id', 'actor_id', 'action', 'details'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function summary(): string
    {
        if ($this->action === 'created') {
            return 'created this task';
        }

        if ($this->action === 'commented') {
            return 'left a comment';
        }

        if ($this->action === 'attached') {
            return 'attached '.($this->details['attachments']['to'] ?? 'an image');
        }

        if ($this->action === 'detached') {
            return 'removed the image '.($this->details['attachments']['from'] ?? '');
        }

        $labels = [
            'title' => 'title',
            'description' => 'description',
            'project_status_id' => 'status',
            'priority' => 'priority',
            'type' => 'type',
            'due_date' => 'due date',
            'assignee_id' => 'assignee',
            'reviewer_id' => 'reviewer',
            'cycle_id' => 'cycle',
            'story_points' => 'estimate',
            'blocked_reason' => 'blocked reason',
            'github_url' => 'GitHub reference',
            'checklist' => 'checklist',
            'labels' => 'labels',
            'blocked_by' => 'blocked by',
        ];

        return collect($this->details ?? [])
            ->map(function (array $change, string $field) use ($labels): string {
                $label = $labels[$field] ?? $field;
                $from = $change['from'] ?? null;
                $to = $change['to'] ?? null;

                if ($field === 'blocked_by') {
                    return $to !== null ? "marked this blocked by {$to}" : "removed the blocker {$from}";
                }

                if ($from === null) {
                    return "set {$label} to ".($to ?? 'none');
                }

                if ($to === null) {
                    return "cleared {$label}";
                }

                return "changed {$label} from {$from} to {$to}";
            })
            ->implode('; ');
    }
}
