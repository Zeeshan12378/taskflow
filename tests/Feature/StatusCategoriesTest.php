<?php

namespace Tests\Feature;

use App\Enums\StatusCategory;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StatusCategoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_renamed_blocked_column_still_requires_a_blocked_reason(): void
    {
        $user = User::factory()->create();
        $project = $this->createProject($user);
        $blocked = $project->statuses()->where('name', 'Blocked')->sole();
        $blocked->update(['name' => 'Waiting on vendor']);
        $task = $this->createTask($project, $user);

        Livewire::actingAs($user)
            ->test('projects.board', ['project' => $project->id])
            ->call('moveTask', $task->id, $blocked->id)
            ->assertSet('statusMessage', 'Add a blocked reason in task details before moving this task to Waiting on vendor.');

        $this->assertNotSame($blocked->id, $task->fresh()->project_status_id);
    }

    public function test_a_renamed_review_column_still_requires_a_reviewer(): void
    {
        $user = User::factory()->create();
        $project = $this->createProject($user);
        $review = $project->statuses()->where('name', 'Verify')->sole();
        $review->update(['name' => 'Peer check']);
        $task = $this->createTask($project, $user);

        Livewire::actingAs($user)
            ->test('projects.board', ['project' => $project->id])
            ->call('moveTask', $task->id, $review->id)
            ->assertSet('statusMessage', 'Assign a reviewer in task details before moving this task into review.');

        $this->assertNotSame($review->id, $task->fresh()->project_status_id);
    }

    public function test_a_column_named_blocked_with_another_type_has_no_blocked_rule(): void
    {
        $user = User::factory()->create();
        $project = $this->createProject($user);
        $blocked = $project->statuses()->where('name', 'Blocked')->sole();
        $blocked->update(['category' => StatusCategory::InProgress]);
        $task = $this->createTask($project, $user);

        Livewire::actingAs($user)
            ->test('projects.board', ['project' => $project->id])
            ->call('moveTask', $task->id, $blocked->id)
            ->assertSet('statusMessage', 'Task moved to Blocked.');

        $this->assertSame($blocked->id, $task->fresh()->project_status_id);
    }

    public function test_columns_created_without_a_type_get_one_from_their_name(): void
    {
        $project = User::factory()->create()->projects()->create(['name' => 'Guessing']);

        $this->assertSame(StatusCategory::Review, $project->statuses()->create(['name' => 'QA', 'position' => 0])->category);
        $this->assertSame(StatusCategory::Blocked, $project->statuses()->create(['name' => 'blocked', 'position' => 1])->category);
        $this->assertSame(StatusCategory::Done, $project->statuses()->create(['name' => 'Shipped', 'position' => 2, 'is_complete' => true])->category);
        $this->assertSame(StatusCategory::InProgress, $project->statuses()->create(['name' => 'Design', 'position' => 3])->category);
    }

    public function test_project_settings_save_the_column_type(): void
    {
        $user = User::factory()->create();
        $project = $this->createProject($user);

        Livewire::actingAs($user)
            ->test('projects.form', ['project' => $project->id])
            ->set('statusName', 'Waiting on legal')
            ->set('statusCategory', StatusCategory::Blocked->value)
            ->call('saveStatus')
            ->assertHasNoErrors();

        $this->assertTrue($project->statuses()->where('name', 'Waiting on legal')->sole()->isBlocked());
    }

    public function test_project_settings_reject_an_unknown_column_type(): void
    {
        $user = User::factory()->create();
        $project = $this->createProject($user);

        Livewire::actingAs($user)
            ->test('projects.form', ['project' => $project->id])
            ->set('statusName', 'Odd column')
            ->set('statusCategory', 'archived')
            ->call('saveStatus')
            ->assertHasErrors(['statusCategory']);
    }

    public function test_an_empty_rich_text_blocked_reason_does_not_unlock_the_blocked_column(): void
    {
        $user = User::factory()->create();
        $project = $this->createProject($user);
        $blocked = $project->statuses()->where('name', 'Blocked')->sole();
        $task = $this->createTask($project, $user);
        $task->update(['blocked_reason' => '<p></p>']);

        Livewire::actingAs($user)
            ->test('projects.board', ['project' => $project->id])
            ->call('moveTask', $task->id, $blocked->id)
            ->assertSet('statusMessage', 'Add a blocked reason in task details before moving this task to Blocked.');

        $this->assertNotSame($blocked->id, $task->fresh()->project_status_id);
    }

    public function test_moving_a_task_out_of_blocked_clears_its_blocked_reason(): void
    {
        $user = User::factory()->create();
        $project = $this->createProject($user);
        $blocked = $project->statuses()->where('name', 'Blocked')->sole();
        $inProgress = $project->statuses()->where('name', 'In Progress')->sole();
        $task = $this->createTask($project, $user);
        $task->update(['project_status_id' => $blocked->id, 'blocked_reason' => '<p>Waiting on the API key</p>']);

        Livewire::actingAs($user)
            ->test('projects.board', ['project' => $project->id])
            ->call('moveTask', $task->id, $inProgress->id)
            ->assertSet('statusMessage', 'Task moved to In Progress.');

        $this->assertSame($inProgress->id, $task->fresh()->project_status_id);
        $this->assertNull($task->fresh()->blocked_reason);
    }

    private function createProject(User $owner): Project
    {
        $project = $owner->projects()->create(['name' => 'Categories']);
        $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);

        return $project;
    }

    private function createTask(Project $project, User $reporter): Task
    {
        return $project->tasks()->create([
            'user_id' => $reporter->id,
            'project_status_id' => $project->statuses()->where('name', 'To Do')->value('id'),
            'title' => 'Ship the thing',
            'type' => 'task',
            'priority' => 'medium',
        ]);
    }
}
