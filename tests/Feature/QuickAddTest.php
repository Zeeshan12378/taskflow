<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuickAddTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_one_line_task_is_created_with_its_fields(): void
    {
        $this->travelTo('2026-12-17 09:00:00');
        $owner = User::factory()->create();
        $sara = User::factory()->create(['name' => 'Sara Khan', 'email' => 'sara@example.com']);
        $this->createProject($owner, 'Marketing');
        $website = $this->createProject($owner, 'Website refresh');
        $website->members()->attach($sara->id, ['role' => 'member']);

        Livewire::actingAs($owner)
            ->test('quick-add')
            ->set('input', 'Fix login bug @sara tomorrow !high #wr')
            ->call('create')
            ->assertHasNoErrors()
            ->assertSee('Created WR-1 in Website refresh.');

        $task = Task::query()->sole();
        $this->assertSame($website->id, $task->project_id);
        $this->assertSame('Fix login bug', $task->title);
        $this->assertSame($sara->id, $task->assignee_id);
        $this->assertSame('high', $task->priority);
        $this->assertSame('2026-12-18', $task->due_date->toDateString());
        $this->assertSame('To Do', $task->status->name);
    }

    public function test_unknown_people_and_projects_are_reported_instead_of_guessed(): void
    {
        $owner = User::factory()->create();
        $this->createProject($owner, 'Website refresh');

        Livewire::actingAs($owner)
            ->test('quick-add')
            ->set('input', 'Fix login @nobody')
            ->call('create')
            ->assertHasErrors('input')
            ->set('input', 'Fix login #nope')
            ->call('create')
            ->assertHasErrors('input');

        $this->assertSame(0, Task::query()->count());
    }

    public function test_typing_a_key_offers_to_jump_to_that_task(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProject($owner, 'Website refresh');
        $project->tasks()->create([
            'user_id' => $owner->id,
            'project_status_id' => $project->statuses()->firstOrFail()->id,
            'title' => 'Write the hero copy',
            'priority' => 'medium',
        ]);

        Livewire::actingAs($owner)
            ->test('quick-add')
            ->set('input', 'wr-1')
            ->assertSee('Jump to')
            ->assertSee('Write the hero copy');
    }

    public function test_other_peoples_projects_are_not_reachable(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $this->createProject($owner, 'Website refresh');

        Livewire::actingAs($stranger)
            ->test('quick-add')
            ->set('input', 'Sneaky task #wr')
            ->call('create')
            ->assertHasErrors('input');

        $this->assertSame(0, Task::query()->count());
    }

    private function createProject(User $owner, string $name): Project
    {
        $project = $owner->projects()->create(['name' => $name]);
        $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);

        return $project;
    }
}
