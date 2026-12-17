<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TaskKeysTest extends TestCase
{
    use RefreshDatabase;

    public function test_projects_get_a_key_and_tasks_count_up_inside_each_project(): void
    {
        $owner = User::factory()->create();
        $website = $this->createProject($owner, 'Website refresh');
        $launch = $this->createProject($owner, 'Launch');

        $first = $this->createTask($website, 'First');
        $second = $this->createTask($website, 'Second');
        $other = $this->createTask($launch, 'Other');

        $this->assertSame('WR', $website->key);
        $this->assertSame('LAUN', $launch->key);
        $this->assertSame('WR-1', $first->issueKey());
        $this->assertSame('WR-2', $second->issueKey());
        $this->assertSame('LAUN-1', $other->issueKey());
        $this->assertSame(3, $website->fresh()->next_task_number);
    }

    public function test_suggested_keys_are_short_uppercase_and_start_with_a_letter(): void
    {
        $this->assertSame('MAR', Project::suggestKey('Mobile app redesign'));
        $this->assertSame('CAFE', Project::suggestKey('Café'));
        $this->assertSame('P2026', Project::suggestKey('2026'));
        $this->assertSame('PX', Project::suggestKey('!!!'));
    }

    public function test_board_search_finds_a_task_by_its_key(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProject($owner, 'Website refresh');
        $this->createTask($project, 'Write copy');
        $this->createTask($project, 'Ship banner');

        Livewire::actingAs($owner)
            ->test('projects.board', ['project' => $project->id])
            ->set('search', 'wr-2')
            ->assertSee('Ship banner')
            ->assertDontSee('Write copy');
    }

    public function test_project_key_can_be_changed_in_settings(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProject($owner, 'Website refresh');
        $task = $this->createTask($project, 'Write copy');

        Livewire::actingAs($owner)
            ->test('projects.form', ['project' => $project->id])
            ->set('projectKey', '1bad')
            ->call('saveField', 'projectKey')
            ->assertHasErrors('projectKey')
            ->set('projectKey', 'web')
            ->call('saveField', 'projectKey')
            ->assertHasNoErrors();

        $this->assertSame('WEB-1', $task->fresh()->issueKey());
    }

    private function createProject(User $owner, string $name): Project
    {
        $project = $owner->projects()->create(['name' => $name]);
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
