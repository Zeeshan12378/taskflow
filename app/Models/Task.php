<?php

namespace App\Models;

use App\Events\TaskActivityRecorded;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class Task extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Task $task): void {
            if ($task->number === null && $task->project !== null) {
                $task->number = $task->project->claimTaskNumber();
            }

            if (! $task->isDirty('board_position')) {
                $task->board_position = (static::query()
                    ->where('project_status_id', $task->project_status_id)
                    ->max('board_position') ?? -1) + 1;
            }
        });

        static::updating(function (Task $task): void {
            if ($task->isDirty('project_status_id') && ! $task->isDirty('board_position')) {
                $task->board_position = (static::query()
                    ->where('project_status_id', $task->project_status_id)
                    ->max('board_position') ?? -1) + 1;
            }
        });

        static::deleting(function (Task $task): void {
            $task->attachments()->get()->each->delete();
        });

        static::created(function (Task $task): void {
            $task->recordActivity('created', ['title' => ['to' => $task->title]]);
        });

        static::updated(function (Task $task): void {
            $previous = $task->getPrevious();
            $changes = $task->getChanges();
            $tracked = ['title', 'description', 'project_status_id', 'priority', 'type', 'due_date', 'assignee_id', 'reviewer_id', 'cycle_id', 'story_points', 'blocked_reason', 'github_url', 'checklist'];
            $details = [];

            foreach ($tracked as $field) {
                if (! array_key_exists($field, $changes)) {
                    continue;
                }

                $from = $task->activityValue($field, $previous[$field] ?? null);
                $to = $task->activityValue($field, $changes[$field]);

                if ($field === 'checklist' && $from === $to) {
                    continue;
                }

                $details[$field] = [
                    'from' => $from,
                    'to' => $to,
                ];
            }

            if ($details !== []) {
                $task->recordActivity('updated', $details);
            }
        });
    }

    public const TYPES = ['task', 'bug', 'feature'];

    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    /**
     * How many levels a task tree may have: task, subtask and sub-subtask.
     */
    public const MAX_DEPTH = 3;

    protected $fillable = [
        'project_id',
        'parent_id',
        'user_id',
        'assignee_id',
        'reviewer_id',
        'cycle_id',
        'story_points',
        'project_status_id',
        'type',
        'blocked_reason',
        'title',
        'description',
        'priority',
        'due_date',
        'github_url',
        'checklist',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'story_points' => 'integer',
            'board_position' => 'integer',
            'checklist' => 'array',
        ];
    }

    /**
     * The Jira-style key, such as WEB-12. Pass the project when it is already
     * loaded elsewhere, to avoid a query per task.
     */
    public function issueKey(?Project $project = null): string
    {
        return ($project ?? $this->project)->key.'-'.$this->number;
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Task, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'parent_id');
    }

    /** @return HasMany<Task, $this> */
    public function subtasks(): HasMany
    {
        return $this->hasMany(Task::class, 'parent_id')->orderBy('board_position')->orderBy('id');
    }

    /**
     * The tasks above this one, from the top-level task down to the direct parent.
     *
     * @return Collection<int, Task>
     */
    public function ancestors(): Collection
    {
        $ancestors = new Collection;
        $parent = $this->parent;

        while ($parent !== null && $ancestors->count() < self::MAX_DEPTH) {
            $ancestors->prepend($parent);
            $parent = $parent->parent;
        }

        return $ancestors;
    }

    /**
     * 1 for a top-level task, 2 for a subtask, 3 for a sub-subtask.
     */
    public function depth(): int
    {
        return $this->ancestors()->count() + 1;
    }

    public function canHaveSubtasks(): bool
    {
        return $this->depth() < self::MAX_DEPTH;
    }

    /**
     * Tasks that must be done before this one can finish.
     *
     * @return BelongsToMany<Task, $this>
     */
    public function blockedBy(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_dependencies', 'task_id', 'blocking_task_id')->withPivot('id', 'nudged_at')->withTimestamps();
    }

    /**
     * Tasks waiting for this one.
     *
     * @return BelongsToMany<Task, $this>
     */
    public function blocking(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_dependencies', 'blocking_task_id', 'task_id')->withTimestamps();
    }

    /**
     * True when linking this task as blocked by $blocker would close a loop,
     * because $blocker already waits on this task, directly or through others.
     */
    public function wouldCreateDependencyCycle(Task $blocker): bool
    {
        if ($blocker->is($this)) {
            return true;
        }

        $visited = [];
        $frontier = [$blocker->id];

        while ($frontier !== []) {
            if (in_array($this->id, $frontier, true)) {
                return true;
            }

            $visited = array_merge($visited, $frontier);
            $frontier = DB::table('task_dependencies')
                ->whereIn('task_id', $frontier)
                ->whereNotIn('blocking_task_id', $visited)
                ->distinct()
                ->pluck('blocking_task_id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();
        }

        return false;
    }

    /** @return BelongsTo<ProjectStatus, $this> */
    public function status(): BelongsTo
    {
        return $this->belongsTo(ProjectStatus::class, 'project_status_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /** @return BelongsTo<Cycle, $this> */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(Cycle::class);
    }

    /** @return BelongsToMany<ProjectLabel, $this> */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(ProjectLabel::class)->withTimestamps()->orderBy('name');
    }

    /**
     * People who follow this task to hear about its changes and comments.
     *
     * @return BelongsToMany<User, $this>
     */
    public function watchers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'task_watchers')->withTimestamps();
    }

    /** @return HasMany<TaskComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class);
    }

    /** @return HasMany<TaskAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class)->latest();
    }

    /** @return HasMany<TaskActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(TaskActivity::class);
    }

    /**
     * Saves an activity entry now and lets listeners (such as inbox notifications) react after commit.
     *
     * @param  array<string, mixed>  $details
     */
    public function recordActivity(string $action, array $details = []): TaskActivity
    {
        $activity = $this->activities()->create([
            'actor_id' => Auth::id(),
            'action' => $action,
            'details' => $details,
        ]);

        TaskActivityRecorded::dispatch($activity);

        return $activity;
    }

    private function activityValue(string $field, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field) {
            'checklist' => $this->checklistSummary($value),
            'project_status_id' => ProjectStatus::query()->whereKey($value)->value('name') ?? 'Unknown status',
            'assignee_id' => User::query()->whereKey($value)->value('name') ?? 'Unknown person',
            'reviewer_id' => User::query()->whereKey($value)->value('name') ?? 'Unknown person',
            'cycle_id' => Cycle::query()->whereKey($value)->value('name') ?? 'Unknown cycle',
            'priority', 'type' => ucfirst((string) $value),
            'story_points' => (string) $value.' points',
            'due_date' => (string) $value,
            'description', 'blocked_reason' => RichText::plainText((string) $value),
            default => (string) $value,
        };
    }

    private function checklistSummary(mixed $value): string
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if (! is_array($value)) {
            return '0 checklist items';
        }

        $completedItems = count(array_filter(
            $value,
            fn (mixed $item): bool => is_array($item) && (bool) ($item['completed'] ?? false),
        ));

        return $completedItems.' of '.count($value).' checklist items complete';
    }

    public function isBlocked(): bool
    {
        return $this->status?->isBlocked() ?? false;
    }
}
