<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TaskDependenciesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_blocker_is_found_by_key_and_linked(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProject($owner);
        $design = $this->createTask($project, 'Design the page');
        $build = $this->createTask($project, 'Build the page');

        Livewire::actingAs($owner)
            ->test('tasks.dependencies', ['projectId' => $project->id, 'taskId' => $build->id])
            ->set('search', 'wr-1')
            ->assertSee('Design the page')
            ->call('addBlocker', $design->id)
            ->assertSee('Waiting on 1 task')
            ->assertDispatched('task-modal-refresh');

        $this->assertSame([$design->id], $build->blockedBy()->pluck('tasks.id')->all());
        $this->assertSame([$build->id], $design->blocking()->pluck('tasks.id')->all());
        $this->assertSame('marked this blocked by WR-1 Design the page', $build->activities()->latest('id')->first()->summary());

        Livewire::actingAs($owner)
            ->test('projects.board', ['project' => $project->id])
            ->assertSee('Waiting on 1');
    }

    public function test_links_that_would_loop_are_refused(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProject($owner);
        $first = $this->createTask($project, 'First');
        $second = $this->createTask($project, 'Second');
        $third = $this->createTask($project, 'Third');
        $second->blockedBy()->attach($first->id);
        $third->blockedBy()->attach($second->id);

        Livewire::actingAs($owner)
            ->test('tasks.dependencies', ['projectId' => $project->id, 'taskId' => $first->id])
            ->call('addBlocker', $third->id)
            ->assertSee('WR-3 already waits on this task');

        $this->assertSame(0, $first->blockedBy()->count());
        $this->assertTrue($first->wouldCreateDependencyCycle($first));
    }

    public function test_a_blocker_can_be_removed(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProject($owner);
        $design = $this->createTask($project, 'Design the page');
        $build = $this->createTask($project, 'Build the page');
        $build->blockedBy()->attach($design->id);

        Livewire::actingAs($owner)
            ->test('tasks.dependencies', ['projectId' => $project->id, 'taskId' => $build->id])
            ->call('removeBlocker', $design->id)
            ->assertSee('Nothing is blocking this task.');

        $this->assertSame(0, $build->blockedBy()->count());
    }

    public function test_finishing_the_last_blocker_tells_the_waiting_assignee(): void
    {
        $owner = User::factory()->create();
        $builder = User::factory()->create();
        $project = $this->createProject($owner);
        $project->members()->attach($builder->id, ['role' => 'member']);
        $design = $this->createTask($project, 'Design the page');
        $copy = $this->createTask($project, 'Write the copy');
        $build = $this->createTask($project, 'Build the page');
        $build->update(['assignee_id' => $builder->id]);
        $build->blockedBy()->attach([$design->id, $copy->id]);
        $complete = $project->statuses()->where('name', 'Complete')->firstOrFail();

        $this->actingAs($owner);
        $design->update(['project_status_id' => $complete->id]);

        $this->assertSame(0, $builder->notifications()->get()->where('data.kind', 'unblocked')->count());

        $copy->update(['project_status_id' => $complete->id]);

        $notification = $builder->notifications()->get()->where('data.kind', 'unblocked')->sole();
        $this->assertSame($build->id, $notification->data['task_id']);
    }

    public function test_viewers_see_links_but_cannot_change_them(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $project = $this->createProject($owner);
        $project->members()->attach($viewer->id, ['role' => 'viewer']);
        $design = $this->createTask($project, 'Design the page');
        $build = $this->createTask($project, 'Build the page');
        $build->blockedBy()->attach($design->id);

        Livewire::actingAs($viewer)
            ->test('tasks.dependencies', ['projectId' => $project->id, 'taskId' => $build->id])
            ->assertSee('Design the page')
            ->assertDontSee('Add a blocker')
            ->call('removeBlocker', $design->id)
            ->assertForbidden();

        $this->assertSame(1, $build->blockedBy()->count());
    }

    private function createProject(User $owner): Project
    {
        $project = $owner->projects()->create(['name' => 'Website refresh']);
        $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);

        return $project;
    }

    private function createTask(Project $project, string $title): Task
    {
        return $project->tasks()->create([
            'user_id' => $project->user_id,
            'project_status_id' => $project->statuses()->firstOrFail()->id,
            'title' => $title,
            'priority' => 'medium',
        ]);
    }
}
