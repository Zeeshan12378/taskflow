<?php

namespace App\Listeners;

use App\Actions\Tasks\NotifyTaskParticipants;
use App\Events\TaskActivityRecorded;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Sends inbox notifications for task activity on the queue, so saving a task never waits on them.
 */
class SendTaskActivityNotifications implements ShouldQueue
{
    public bool $deleteWhenMissingModels = true;

    public int $tries = 3;

    public function __construct(private NotifyTaskParticipants $notifyTaskParticipants) {}

    public function handle(TaskActivityRecorded $event): void
    {
        $this->notifyTaskParticipants->handle($event->activity);
    }
}
