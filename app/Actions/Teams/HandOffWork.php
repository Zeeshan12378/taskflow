<?php

namespace App\Actions\Teams;

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Marks someone as away and moves their open tasks in a team's projects to a
 * backup, so nothing waits on a person who is not there. Each reassignment is
 * recorded in the task's activity and notifies the backup as usual.
 */
class HandOffWork
{
    /**
     * @return int How many tasks were handed to the backup.
     */
    public function handle(Team $team, User $away, User $backup, CarbonInterface $until): int
    {
        return DB::transaction(function () use ($team, $away, $backup, $until): int {
            $away->forceFill(['away_until' => $until->toDateString(), 'away_backup_id' => $backup->id])->save();

            $tasks = Task::query()
                ->with('project')
                ->whereIn('project_id', $team->projects()->select('id'))
                ->where('assignee_id', $away->id)
                ->whereHas('status', fn (Builder $status) => $status->where('is_complete', false))
                ->get()
                ->filter(fn (Task $task): bool => $task->project instanceof Project && $task->project->canEditTasks($backup));

            $tasks->each(fn (Task $task) => $task->update(['assignee_id' => $backup->id]));

            return $tasks->count();
        });
    }

    public function endAway(User $user): void
    {
        $user->forceFill(['away_until' => null, 'away_backup_id' => null])->save();
    }
}
