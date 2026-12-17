<?php

namespace App\Events;

use App\Models\TaskActivity;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired once a task's activity entry is saved and its transaction has committed.
 */
class TaskActivityRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public TaskActivity $activity) {}
}
