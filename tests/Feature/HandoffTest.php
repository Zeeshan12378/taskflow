<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Support\TeamPulse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HandoffTest extends TestCase
{
    use RefreshDatabase;

    public function test_going_away_hands_open_team_tasks_to_the_backup(): void
    {
        [$team, $owner, $sara, $project] = $this->teamWithProject();
        $open = $this->createTask($project, 'Write the pricing copy', ['assignee_id' => $sara->id]);
        $done = $this->createTask($project, 'Pick a font', ['assignee_id' => $sara->id, 'project_status_id' => $project->statuses()->where('is_complete', true)->firstOrFail()->id]);
        $personal = $sara->projects()->create(['name' => 'Side project']);
        $personal->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);
        $outside = $this->createTask($personal, 'Personal errand', ['assignee_id' => $sara->id]);

        Livewire::actingAs($sara)
            ->test('teams.pulse', ['team' => $team->id])
            ->set('awayUntil', today()->addDays(7)->toDateString())
            ->set('awayBackupId', (string) $owner->id)
            ->call('handOff')
            ->assertHasNoErrors()
            ->assertSee('1 open task moved to Olivia Owner.')
            ->assertSee('Away until '.today()->addDays(7)->format('M j').' · Olivia Owner covering');

        $this->assertSame($owner->id, $open->fresh()->assignee_id);
        $this->assertSame($sara->id, $done->fresh()->assignee_id);
        $this->assertSame($sara->id, $outside->fresh()->assignee_id);
        $this->assertSame($sara->id, $open->activities()->latest('id')->firstOrFail()->actor_id);
        $this->assertSame('assigned', $owner->notifications()->firstOrFail()->data['kind']);

        $sara->refresh();
        $this->assertTrue($sara->isAway());
        $this->assertSame('Sara Khan is away until '.today()->addDays(7)->format('M j').'. Olivia Owner is covering their work.', TeamPulse::capacityWarning($sara));

        Livewire::actingAs($sara)
            ->test('teams.pulse', ['team' => $team->id])
            ->call('comeBack')
            ->assertSee('Welcome back.');

        $this->assertFalse($sara->fresh()->isAway());
        $this->assertSame($owner->id, $open->fresh()->assignee_id);
    }

    public function test_the_backup_must_be_a_teammate_and_the_date_must_be_ahead(): void
    {
        [$team, $owner, $sara] = $this->teamWithProject();
        $stranger = User::factory()->create();

        Livewire::actingAs($sara)
            ->test('teams.pulse', ['team' => $team->id])
            ->set('awayUntil', today()->subDay()->toDateString())
            ->set('awayBackupId', (string) $stranger->id)
            ->call('handOff')
            ->assertHasErrors(['awayUntil', 'awayBackupId']);

        Livewire::actingAs($sara)
            ->test('teams.pulse', ['team' => $team->id])
            ->set('awayUntil', today()->addDay()->toDateString())
            ->set('awayBackupId', (string) $sara->id)
            ->call('handOff')
            ->assertHasErrors(['awayBackupId']);

        $this->assertFalse($sara->fresh()->isAway());
    }

    public function test_tasks_stay_put_when_the_backup_cannot_edit_them(): void
    {
        [$team, $owner, $sara, $project] = $this->teamWithProject();
        $viewer = User::factory()->create(['name' => 'Victor Viewer']);
        $team->members()->attach($viewer->id, ['role' => 'viewer']);
        $task = $this->createTask($project, 'Write the pricing copy', ['assignee_id' => $sara->id]);

        Livewire::actingAs($sara)
            ->test('teams.pulse', ['team' => $team->id])
            ->set('awayUntil', today()->addDays(3)->toDateString())
            ->set('awayBackupId', (string) $viewer->id)
            ->call('handOff')
            ->assertHasNoErrors()
            ->assertSee('You had no open tasks here to hand over.');

        $this->assertSame($sara->id, $task->fresh()->assignee_id);
    }

    /**
     * @return array{0: Team, 1: User, 2: User, 3: Project}
     */
    private function teamWithProject(): array
    {
        $owner = User::factory()->create(['name' => 'Olivia Owner']);
        $sara = User::factory()->create(['name' => 'Sara Khan']);
        $team = Team::query()->create(['owner_id' => $owner->id, 'name' => 'Test team']);
        $team->members()->attach($owner->id, ['role' => 'owner']);
        $team->members()->attach($sara->id, ['role' => 'member']);
        $project = $owner->projects()->create(['name' => 'Website refresh', 'team_id' => $team->id]);
        $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);

        return [$team, $owner, $sara, $project];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createTask(Project $project, string $title, array $attributes = []): Task
    {
        return $project->tasks()->create([
            'user_id' => $project->user_id,
            'project_status_id' => $project->statuses()->firstOrFail()->id,
            'title' => $title,
            'priority' => 'medium',
            ...$attributes,
        ]);
    }
}
