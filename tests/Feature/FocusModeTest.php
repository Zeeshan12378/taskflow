<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class FocusModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_notifications_that_arrive_during_focus_wait_until_it_ends(): void
    {
        $user = User::factory()->create();
        $task = $this->createTask($user);
        $this->notify($user, $task, 'Arrived before focus', now()->subHour());

        Livewire::actingAs($user)->test('focus-mode')->call('start', 25)->assertSee('Focus until');
        $user->refresh();
        $this->assertTrue($user->isFocusing());

        $this->travel(5)->minutes();
        $this->notify($user, $task, 'Arrived during focus', now());

        $this->assertSame(1, $user->visibleUnreadNotifications()->count());

        Livewire::actingAs($user)
            ->test('notifications.index')
            ->assertSee('Arrived before focus')
            ->assertDontSee('Arrived during focus')
            ->assertSee('1 more notification waiting until your focus ends');

        $this->travel(25)->minutes();
        $user->refresh();
        $this->assertFalse($user->isFocusing());
        $this->assertSame(2, $user->visibleUnreadNotifications()->count());

        Livewire::actingAs($user)
            ->test('notifications.index')
            ->assertSee('Arrived during focus');
    }

    public function test_ending_focus_early_releases_held_notifications(): void
    {
        $user = User::factory()->create();
        $task = $this->createTask($user);
        $user->startFocus(50);
        $this->travel(1)->minutes();
        $this->notify($user, $task, 'Arrived during focus', now());

        Livewire::actingAs($user)->test('focus-mode')->call('end');

        $user->refresh();
        $this->assertNull($user->focus_until);
        $this->assertSame(1, $user->visibleUnreadNotifications()->count());
    }

    public function test_only_the_offered_focus_lengths_are_accepted(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test('focus-mode')->call('start', 600)->assertStatus(422);

        $this->assertNull($user->fresh()->focus_until);
    }

    public function test_extending_focus_keeps_holding_from_when_it_started(): void
    {
        $user = User::factory()->create();
        $user->startFocus(25);
        $startedAt = $user->fresh()->focus_started_at;

        $this->travel(20)->minutes();
        $user->startFocus(25);

        $this->assertTrue($user->fresh()->focus_started_at->equalTo($startedAt));
        $this->assertTrue($user->fresh()->focus_until->greaterThan(now()->addMinutes(24)));
    }

    private function createTask(User $owner): Task
    {
        $project = $owner->projects()->create(['name' => 'Website refresh']);
        $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);

        return $project->tasks()->create([
            'user_id' => $owner->id,
            'project_status_id' => $project->statuses()->firstOrFail()->id,
            'title' => 'Refresh the homepage',
            'priority' => 'medium',
        ]);
    }

    private function notify(User $user, Task $task, string $actorName, \DateTimeInterface $at): void
    {
        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => TaskNotification::class,
            'data' => [
                'kind' => 'updated',
                'task_id' => $task->id,
                'project_id' => $task->project_id,
                'task_title' => $task->title,
                'project_name' => 'Website refresh',
                'actor_id' => $user->id,
                'actor_name' => $actorName,
                'message' => 'updated a task you are involved in',
            ],
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }
}
