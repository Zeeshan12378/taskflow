<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SubtasksTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_subtask_is_added_in_the_first_to_do_column_and_stays_off_the_board(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProject($owner);
        $parent = $this->createTask($project, 'Launch the website');

        Livewire::actingAs($owner)
            ->test('tasks.subtasks', ['projectId' => $project->id, 'taskId' => $parent->id])
            ->set('newSubtaskTitle', 'Write the hero copy')
            ->call('addSubtask')
            ->assertHasNoErrors()
            ->assertSee('Write the hero copy')
            ->assertSee('0 of 1 done')
            ->assertDispatched('task-modal-refresh');

        $subtask = $parent->subtasks()->sole();
        $this->assertSame('To Do', $subtask->status->name);
        $this->assertSame($owner->id, $subtask->user_id);
        $this->assertSame('WR-2', $subtask->issueKey());

        Livewire::actingAs($owner)
            ->test('projects.board', ['project' => $project->id])
            ->assertSee('Launch the website')
            ->assertDontSee('Write the hero copy')
            ->assertSee('0/1')
            ->set('search', 'hero')
            ->assertSee('Write the hero copy');
    }

    public function test_ticking_a_subtask_moves_it_to_done_and_back(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProject($owner);
        $parent = $this->createTask($project, 'Launch the website');
        $subtask = $this->createTask($project, 'Write the hero copy', $parent);

        $component = Livewire::actingAs($owner)
            ->test('tasks.subtasks', ['projectId' => $project->id, 'taskId' => $parent->id])
            ->call('toggleSubtask', $subtask->id)
            ->assertSee('1 of 1 done');

        $this->assertSame('Complete', $subtask->fresh()->status->name);

        $component->call('toggleSubtask', $subtask->id)->assertSee('0 of 1 done');

        $this->assertSame('To Do', $subtask->fresh()->status->name);
    }

    public function test_subtasks_nest_three_levels_deep_at_most(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProject($owner);
        $task = $this->createTask($project, 'Launch');
        $subtask = $this->createTask($project, 'Design', $task);
        $subSubtask = $this->createTask($project, 'Pick colours', $subtask);

        $this->assertSame(3, $subSubtask->depth());
        $this->assertSame([$task->id, $subtask->id], $subSubtask->ancestors()->pluck('id')->all());

        Livewire::actingAs($owner)
            ->test('tasks.subtasks', ['projectId' => $project->id, 'taskId' => $subtask->id])
            ->assertSee('Add a subtask and press Enter');

        Livewire::actingAs($owner)
            ->test('tasks.subtasks', ['projectId' => $project->id, 'taskId' => $subSubtask->id])
            ->assertDontSee('Add a subtask and press Enter')
            ->set('newSubtaskTitle', 'Too deep')
            ->call('addSubtask')
            ->assertStatus(422);

        $this->assertSame(0, $subSubtask->subtasks()->count());
    }

    public function test_deleting_a_task_deletes_its_subtasks(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProject($owner);
        $task = $this->createTask($project, 'Launch');
        $subtask = $this->createTask($project, 'Design', $task);
        $subSubtask = $this->createTask($project, 'Pick colours', $subtask);

        $task->delete();

        $this->assertModelMissing($subtask);
        $this->assertModelMissing($subSubtask);
    }

    public function test_opening_a_subtask_in_the_modal_asks_the_board_to_show_it(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProject($owner);
        $task = $this->createTask($project, 'Launch');
        $subtask = $this->createTask($project, 'Design', $task);

        Livewire::actingAs($owner)
            ->test('tasks.subtasks', ['projectId' => $project->id, 'taskId' => $task->id, 'modal' => true])
            ->call('openSubtask', $subtask->id)
            ->assertDispatched('task-modal-open', taskId: $subtask->id);

        Livewire::actingAs($owner)
            ->test('projects.board', ['project' => $project->id])
            ->dispatch('task-modal-open', taskId: $subtask->id)
            ->assertSet('taskModalOpen', true)
            ->assertSet('modalTaskId', $subtask->id);
    }

    public function test_viewers_can_open_tasks_on_the_board_but_not_add_or_tick_subtasks(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $team = Team::query()->create(['owner_id' => $owner->id, 'name' => 'Test team']);
        $team->members()->attach($owner->id, ['role' => 'owner']);
        $team->members()->attach($viewer->id, ['role' => 'viewer']);
        $project = $owner->projects()->create(['name' => 'Website refresh', 'team_id' => $team->id]);
        $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);
        $task = $this->createTask($project, 'Launch');
        $subtask = $this->createTask($project, 'Design', $task);

        Livewire::actingAs($viewer)
            ->test('projects.board', ['project' => $project->id])
            ->call('openTask', $task->id)
            ->assertSet('modalTaskId', $task->id);

        Livewire::actingAs($viewer)
            ->test('tasks.subtasks', ['projectId' => $project->id, 'taskId' => $task->id])
            ->assertSee('Design')
            ->assertDontSee('Add a subtask and press Enter')
            ->call('toggleSubtask', $subtask->id)
            ->assertForbidden();

        $this->assertSame('To Do', $subtask->fresh()->status->name);
    }

    private function createProject(User $owner): Project
    {
        $project = $owner->projects()->create(['name' => 'Website refresh']);
        $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);

        return $project;
    }

    private function createTask(Project $project, string $title, ?Task $parent = null): Task
    {
        return $project->tasks()->create([
            'parent_id' => $parent?->id,
            'user_id' => $project->user_id,
            'project_status_id' => $project->statuses()->firstOrFail()->id,
            'title' => $title,
            'priority' => 'medium',
        ]);
    }
}
