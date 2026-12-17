<?php

namespace App\Actions\Cycles;

use App\Models\Cycle;
use App\Models\Project;
use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Completes an active sprint and rolls its open tasks into the backlog or an upcoming sprint.
 */
class CompleteCycle
{
    /**
     * Ids of the sprints that can receive the open tasks of the given sprint.
     *
     * @return list<int>
     */
    public function rolloverCycleIds(Project|Team $owner, Cycle $cycle): array
    {
        return $owner->cycles()
            ->where('status', 'planned')
            ->whereDate('end_date', '>=', today())
            ->whereKeyNot($cycle->id)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Pass null to move open tasks to the backlog. Returns how many open tasks were moved.
     */
    public function handle(Cycle $cycle, ?int $rolloverCycleId): int
    {
        return DB::transaction(function () use ($cycle, $rolloverCycleId): int {
            $cycle->recordSnapshot(today(), 'completion');

            $openTasks = $cycle->tasks()
                ->whereHas('status', fn (Builder $status) => $status->where('is_complete', false))
                ->get();

            foreach ($openTasks as $task) {
                $task->update(['cycle_id' => $rolloverCycleId]);
            }

            $cycle->update(['status' => 'completed', 'completed_at' => now()]);

            return $openTasks->count();
        });
    }
}
