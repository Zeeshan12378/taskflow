<?php

namespace App\Actions\Tasks;

use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\User;
use App\Notifications\TaskNotification;

/**
 * Decides who should hear about a task activity entry and sends them an inbox notification.
 */
class NotifyTaskParticipants
{
    /**
     * Fields whose change is worth telling the reporter and assignee about.
     */
    private const NOTIFIABLE_FIELDS = ['title', 'project_status_id', 'priority', 'type', 'due_date', 'cycle_id', 'story_points'];

    public function handle(TaskActivity $activity): void
    {
        $task = $activity->task;
        $actor = $activity->actor;

        if ($task === null || $actor === null) {
            return;
        }

        $projectName = $task->project()->value('name') ?? 'Project';

        foreach ($this->notificationsFor($activity, $task) as [$kind, $userIds]) {
            $recipients = User::query()
                ->whereIn('id', array_filter(array_unique($userIds)))
                ->whereKeyNot($actor->id)
                ->get();

            foreach ($recipients as $recipient) {
                $recipient->notify(new TaskNotification(
                    kind: $kind,
                    taskId: $task->id,
                    projectId: $task->project_id,
                    taskTitle: $task->title,
                    projectName: $projectName,
                    actorId: $actor->id,
                    actorName: $actor->name,
                ));
            }
        }

        $this->notifyUnblockedAssignees($activity, $task, $actor, $projectName);
    }

    /**
     * When a task is finished, tells the assignee of every task that was waiting
     * only on it (and other finished tasks) that their work can start.
     */
    private function notifyUnblockedAssignees(TaskActivity $activity, Task $task, User $actor, string $projectName): void
    {
        if ($activity->action !== 'updated' || ! array_key_exists('project_status_id', $activity->details ?? [])) {
            return;
        }

        if (! $task->status->is_complete) {
            return;
        }

        $unblocked = $task->blocking()
            ->with('assignee')
            ->whereNotNull('assignee_id')
            ->whereDoesntHave('blockedBy.status', fn ($status) => $status->where('is_complete', false))
            ->get();

        foreach ($unblocked as $waiting) {
            if ($waiting->assignee === null || $waiting->assignee->is($actor)) {
                continue;
            }

            $waiting->assignee->notify(new TaskNotification(
                kind: 'unblocked',
                taskId: $waiting->id,
                projectId: $waiting->project_id,
                taskTitle: $waiting->title,
                projectName: $projectName,
                actorId: $actor->id,
                actorName: $actor->name,
            ));
        }
    }

    /**
     * People already told about a comment through an @mention, so they get one notification, not two.
     *
     * @return array<int, int>
     */
    private function mentionedIds(TaskActivity $activity): array
    {
        return array_values(array_map('intval', $activity->details['mentioned_ids'] ?? []));
    }

    /**
     * @return list<array{0: string, 1: array<int, int|null>}>
     */
    private function notificationsFor(TaskActivity $activity, Task $task): array
    {
        $changedFields = array_keys($activity->details ?? []);
        $watcherIds = $task->watchers()->pluck('users.id')->all();

        return match ($activity->action) {
            'created' => array_values(array_filter([
                $task->assignee_id !== null ? ['assigned', [$task->assignee_id]] : null,
                $task->reviewer_id !== null ? ['review_assigned', [$task->reviewer_id]] : null,
            ])),
            'updated' => array_values(array_filter([
                in_array('assignee_id', $changedFields, true) && $task->assignee_id !== null ? ['assigned', [$task->assignee_id]] : null,
                in_array('reviewer_id', $changedFields, true) && $task->reviewer_id !== null ? ['review_assigned', [$task->reviewer_id]] : null,
                array_intersect($changedFields, self::NOTIFIABLE_FIELDS) !== [] ? ['updated', [$task->user_id, $task->assignee_id, ...$watcherIds]] : null,
            ])),
            'commented' => [['commented', array_values(array_diff([$task->user_id, $task->assignee_id, $task->reviewer_id, ...$watcherIds], $this->mentionedIds($activity)))]],
            default => [],
        };
    }
}
