<?php

namespace App\Support;

use App\Enums\StatusCategory;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * A stand-up written from the work itself: what someone finished since
 * yesterday, what they are on now, and what is stuck.
 */
class CheckIn
{
    /**
     * @param  array<int, int>|null  $projectIds  Limit to these projects, such as one team's.
     * @return array{done: Collection<int, Task>, doing: Collection<int, Task>, blocked: Collection<int, Task>}
     */
    public static function for(User $user, ?array $projectIds = null): array
    {
        $since = today()->subDay();

        $finishedTaskIds = TaskActivity::query()
            ->where('actor_id', $user->id)
            ->where('action', 'updated')
            ->where('created_at', '>=', $since)
            ->pluck('task_id')
            ->unique()
            ->all();

        $tasks = fn (): Builder => Task::query()
            ->with(['project:id,key,name', 'status'])
            ->whereIn('project_id', Project::query()->accessibleTo($user)->select('id'))
            ->when($projectIds !== null, fn (Builder $query) => $query->whereIn('project_id', $projectIds));

        $done = $tasks()
            ->whereIn('id', $finishedTaskIds)
            ->where(fn (Builder $query) => $query->where('assignee_id', $user->id)->orWhereNull('assignee_id'))
            ->whereHas('status', fn (Builder $status) => $status->where('is_complete', true))
            ->where('updated_at', '>=', $since)
            ->latest('updated_at')
            ->limit(10)
            ->get();

        $open = $tasks()
            ->where('assignee_id', $user->id)
            ->whereHas('status', fn (Builder $status) => $status->where('is_complete', false))
            ->withCount(['blockedBy as open_blockers_count' => fn (Builder $query) => $query->whereHas('status', fn (Builder $status) => $status->where('is_complete', false))])
            ->latest('updated_at')
            ->get();

        $blocked = $open->filter(fn (Task $task): bool => $task->status->category === StatusCategory::Blocked || (int) $task->getAttribute('open_blockers_count') > 0)->values();
        $doing = $open
            ->reject(fn (Task $task): bool => $blocked->contains($task))
            ->filter(fn (Task $task): bool => in_array($task->status->category, [StatusCategory::InProgress, StatusCategory::Review], true))
            ->values();

        return ['done' => $done, 'doing' => $doing->take(10), 'blocked' => $blocked->take(10)];
    }

    /**
     * The check-in as plain text, ready to paste into chat.
     *
     * @param  array{done: Collection<int, Task>, doing: Collection<int, Task>, blocked: Collection<int, Task>}  $checkIn
     */
    public static function asText(array $checkIn): string
    {
        return implode("\n\n", [
            self::section('Done since yesterday', $checkIn['done']),
            self::section('Working on', $checkIn['doing']),
            self::section('Blocked', $checkIn['blocked']),
        ]);
    }

    /**
     * @param  Collection<int, Task>  $tasks
     */
    private static function section(string $heading, Collection $tasks): string
    {
        if ($tasks->isEmpty()) {
            return $heading."\n- Nothing";
        }

        return $heading."\n".$tasks
            ->map(fn (Task $task): string => '- '.$task->issueKey($task->project).' '.$task->title)
            ->implode("\n");
    }
}
