<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TaskWatchersAndMentionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_member_can_watch_and_unwatch_a_task(): void
    {
        [$owner, $sara, , $task] = $this->projectWithTask();

        $form = Livewire::actingAs($sara)
            ->test('tasks.form', ['project' => $task->project_id, 'task' => $task->id, 'modal' => true])
            ->assertSee('Watch · 0')
            ->call('toggleWatch')
            ->assertSee('Watching · 1');

        $this->assertTrue($task->watchers()->whereKey($sara->id)->exists());

        $form->call('toggleWatch')->assertSee('Watch · 0');
        $this->assertFalse($task->watchers()->whereKey($sara->id)->exists());
    }

    public function test_watchers_hear_about_changes_and_comments(): void
    {
        [$owner, $sara, $omar, $task] = $this->projectWithTask();
        $task->watchers()->attach($sara->id);

        Livewire::actingAs($owner)
            ->test('tasks.form', ['project' => $task->project_id, 'task' => $task->id, 'modal' => true])
            ->set('priority', 'urgent')
            ->call('saveDetailField', 'priority')
            ->assertHasNoErrors();

        Livewire::actingAs($omar)
            ->test('tasks.discussion', ['projectId' => $task->project_id, 'taskId' => $task->id, 'panel' => true])
            ->set('commentBody', '<p>On it</p>')
            ->call('addComment')
            ->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(['updated', 'commented'], $sara->notifications()->get()->pluck('data.kind')->all());
        $this->assertTrue($task->watchers()->whereKey($omar->id)->exists(), 'Commenting should watch the task.');
    }

    public function test_mentioning_a_member_notifies_them_once(): void
    {
        [$owner, $sara, $omar, $task] = $this->projectWithTask();
        $task->watchers()->attach($sara->id);

        Livewire::actingAs($owner)
            ->test('tasks.discussion', ['projectId' => $task->project_id, 'taskId' => $task->id, 'panel' => true])
            ->assertSee('Sara Khan')
            ->set('commentBody', '<p>@Sara can you check this? @Omar Ali too</p>')
            ->call('addComment')
            ->assertHasNoErrors();

        $this->assertSame(['mentioned'], $sara->notifications()->get()->pluck('data.kind')->all());
        $this->assertSame(['mentioned'], $omar->notifications()->get()->pluck('data.kind')->all());
        $this->assertSame(0, $owner->notifications()->count());
    }

    public function test_people_outside_the_project_are_not_mentioned(): void
    {
        [$owner, , , $task] = $this->projectWithTask();
        $stranger = User::factory()->create(['name' => 'Zed Stranger']);

        Livewire::actingAs($owner)
            ->test('tasks.discussion', ['projectId' => $task->project_id, 'taskId' => $task->id, 'panel' => true])
            ->set('commentBody', '<p>@Zed Stranger hello</p>')
            ->call('addComment')
            ->assertHasNoErrors();

        $this->assertSame(0, $stranger->notifications()->count());
    }

    /**
     * @return array{0: User, 1: User, 2: User, 3: Task}
     */
    private function projectWithTask(): array
    {
        $owner = User::factory()->create(['name' => 'Olivia Owner']);
        $sara = User::factory()->create(['name' => 'Sara Khan']);
        $omar = User::factory()->create(['name' => 'Omar Ali']);

        $project = $owner->projects()->create(['name' => 'Website launch']);
        $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);
        $project->members()->attach($sara->id, ['role' => 'member']);
        $project->members()->attach($omar->id, ['role' => 'member']);

        $task = $project->tasks()->create([
            'user_id' => $owner->id,
            'project_status_id' => $project->statuses()->where('name', 'To Do')->value('id'),
            'title' => 'Write the launch post',
            'priority' => 'medium',
        ]);

        return [$owner, $sara, $omar, $task];
    }
}
