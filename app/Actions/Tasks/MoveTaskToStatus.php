<?php

namespace App\Actions\Tasks;

use App\Enums\StatusTransitionBlocker;
use App\Models\ProjectStatus;
use App\Models\Task;
use App\Support\RichText;
use Illuminate\Support\Facades\DB;

/**
 * Applies the workflow rules for moving a task into another column.
 */
class MoveTaskToStatus
{
    /**
     * The rule that stops the task from entering the column, or null when it may enter.
     */
    public function blocker(Task $task, ProjectStatus $status): ?StatusTransitionBlocker
    {
        if ($task->project_status_id === $status->id) {
            return null;
        }

        if ($status->requiresReviewer() && $task->reviewer_id === null) {
            return StatusTransitionBlocker::ReviewerRequired;
        }

        if ($status->isBlocked() && RichText::isEmpty($task->blocked_reason)) {
            return StatusTransitionBlocker::BlockedReasonRequired;
        }

        return null;
    }

    /**
     * Sets the column on the task without saving it, clearing a stale blocked reason.
     */
    public function apply(Task $task, ProjectStatus $status): void
    {
        $task->project_status_id = $status->id;

        if (! $status->isBlocked()) {
            $task->blocked_reason = null;
        }
    }

    /**
     * Moves and saves the task, or returns the rule that stopped it.
     */
    public function handle(Task $task, ProjectStatus $status): ?StatusTransitionBlocker
    {
        $blocker = $this->blocker($task, $status);

        if ($blocker !== null) {
            return $blocker;
        }

        if ($task->project_status_id !== $status->id) {
            $this->apply($task, $status);
            DB::transaction(fn (): bool => $task->save());
        }

        return null;
    }
}
