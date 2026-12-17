<?php

namespace App\Actions\Cycles;

use App\Models\Cycle;
use App\Models\Project;
use App\Models\Team;
use Illuminate\Support\Facades\DB;

/**
 * Plans a new sprint for a project or team, refusing dates that overlap another sprint.
 */
class PlanCycle
{
    /**
     * Returns null when the dates overlap an existing sprint of the same owner.
     */
    public function handle(Project|Team $owner, string $name, ?string $goal, string $startDate, string $endDate): ?Cycle
    {
        return DB::transaction(function () use ($owner, $name, $goal, $startDate, $endDate): ?Cycle {
            $owner->newQuery()->whereKey($owner->getKey())->lockForUpdate()->firstOrFail();

            $overlaps = $owner->cycles()
                ->whereDate('start_date', '<=', $endDate)
                ->whereDate('end_date', '>=', $startDate)
                ->exists();

            if ($overlaps) {
                return null;
            }

            return $owner->cycles()->create([
                'name' => $name,
                'goal' => filled($goal) ? trim($goal) : null,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);
        });
    }
}
