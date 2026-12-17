<?php

namespace App\Support;

use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Signals that help a team look after each other: who is overloaded, and who
 * quietly helped others this week.
 */
class TeamPulse
{
    /**
     * More open tasks than this and a person is flagged as busy.
     */
    public const OPEN_TASK_LIMIT = 8;

    /**
     * More story points due in the next 7 days than this and a person is flagged as busy.
     */
    public const WEEK_POINTS_LIMIT = 13;

    /**
     * Open tasks, and story points due within a week, for each person.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, array{open_tasks: int, week_points: int, busy: bool}>
     */
    public static function workloadFor(array $userIds): array
    {
        $open = Task::query()
            ->whereIn('assignee_id', $userIds)
            ->whereHas('status', fn (Builder $status) => $status->where('is_complete', false))
            ->get(['assignee_id', 'story_points', 'due_date']);

        $weekEnd = today()->addDays(7);
        $workload = [];

        foreach ($userIds as $userId) {
            $tasks = $open->where('assignee_id', $userId);
            $weekPoints = (int) $tasks
                ->filter(fn (Task $task): bool => $task->due_date !== null && Carbon::parse($task->due_date)->lte($weekEnd))
                ->sum('story_points');

            $workload[$userId] = [
                'open_tasks' => $tasks->count(),
                'week_points' => $weekPoints,
                'busy' => $tasks->count() > self::OPEN_TASK_LIMIT || $weekPoints > self::WEEK_POINTS_LIMIT,
            ];
        }

        return $workload;
    }

    /**
     * A short warning when giving this person more work would overload them, or null.
     */
    public static function capacityWarning(User $user): ?string
    {
        if ($user->isAway()) {
            $backup = $user->awayBackup;

            return $user->name.' is away until '.$user->away_until?->format('M j')
                .($backup !== null ? '. '.$backup->name.' is covering their work.' : '.');
        }

        $load = self::workloadFor([$user->id])[$user->id];

        if (! $load['busy']) {
            return null;
        }

        return $user->name.' already has '.$load['open_tasks'].' open tasks'
            .($load['week_points'] > 0 ? ' and '.$load['week_points'].' points due this week' : '')
            .'. Consider someone with more room.';
    }

    /**
     * Credit for work that rarely shows up on a board, over the last 7 days:
     * reviews done for others, helpful comments on others' tasks, and finished
     * tasks that unblocked a teammate.
     *
     * @return Collection<int, array{user: User, reviews: int, helpful_comments: int, unblocks: int, total: int<1, max>}>
     */
    public static function quietCredit(Team $team): Collection
    {
        $members = $team->members()->get()->keyBy('id');

        $activities = TaskActivity::query()
            ->whereIn('actor_id', $members->keys())
            ->where('created_at', '>=', now()->subDays(7))
            ->whereIn('action', ['updated', 'commented'])
            ->whereHas('task.project', fn (Builder $project) => $project->where('team_id', $team->id))
            ->with(['task' => fn ($task) => $task->with('status')->withCount('blocking')])
            ->get();

        $credit = [];

        foreach ($activities as $activity) {
            $task = $activity->task;
            $actorId = (int) $activity->actor_id;

            if ($task === null) {
                continue;
            }

            $credit[$actorId] ??= ['reviews' => 0, 'helpful_comments' => 0, 'unblocks' => 0];
            $statusChanged = array_key_exists('project_status_id', $activity->details ?? []);

            if ($activity->action === 'commented' && ! in_array($actorId, [$task->user_id, $task->assignee_id], true)) {
                $credit[$actorId]['helpful_comments']++;
            }

            if ($statusChanged && $task->reviewer_id === $actorId && $task->assignee_id !== $actorId) {
                $credit[$actorId]['reviews']++;
            }

            if ($statusChanged && $task->status->is_complete && (int) $task->getAttribute('blocking_count') > 0) {
                $credit[$actorId]['unblocks']++;
            }
        }

        return collect($credit)
            ->map(fn (array $counts, int $userId): array => [
                'user' => $members[$userId],
                ...$counts,
                'total' => $counts['reviews'] + $counts['helpful_comments'] + $counts['unblocks'],
            ])
            ->filter(fn (array $row): bool => $row['total'] > 0)
            ->sortByDesc('total')
            ->values();
    }
}
