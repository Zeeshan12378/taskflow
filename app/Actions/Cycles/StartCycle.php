<?php

namespace App\Actions\Cycles;

use App\Enums\CycleStartResult;
use App\Models\Cycle;
use App\Models\Project;
use App\Models\Team;
use Illuminate\Support\Facades\DB;

/**
 * Starts a planned sprint, keeping at most one active sprint per project or team.
 */
class StartCycle
{
    public function handle(Project|Team $owner, Cycle $cycle, string $goal): CycleStartResult
    {
        if ($cycle->end_date->lt(today())) {
            return CycleStartResult::AlreadyEnded;
        }

        return DB::transaction(function () use ($owner, $cycle, $goal): CycleStartResult {
            $owner->newQuery()->whereKey($owner->getKey())->lockForUpdate()->firstOrFail();

            if ($owner->cycles()->where('status', 'active')->exists()) {
                return CycleStartResult::AnotherCycleActive;
            }

            $cycle->update(['goal' => $goal, 'status' => 'active', 'started_at' => now()]);
            $cycle->recordSnapshot(today(), 'start');

            return CycleStartResult::Started;
        });
    }
}
