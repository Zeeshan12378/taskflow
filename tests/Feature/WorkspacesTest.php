<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WorkspacesTest extends TestCase
{
    use RefreshDatabase;

    public function test_switching_workspace_limits_projects_to_that_team(): void
    {
        $user = User::factory()->create();
        $team = $this->createTeam($user, 'Design team');
        $this->createProject($user, $team, 'Team roadmap');
        $this->createProject($user, null, 'Personal errands');

        Livewire::actingAs($user)
            ->test('workspace-switcher')
            ->assertSee('All workspaces')
            ->call('switchTo', $team->id)
            ->assertRedirect(route('dashboard'));

        $this->assertSame($team->id, $user->fresh()->current_team_id);

        Livewire::actingAs($user->fresh())
            ->test('projects.index')
            ->assertSee('Team roadmap')
            ->assertDontSee('Personal errands');

        $this->assertSame(1, Livewire::actingAs($user->fresh())->test('dashboard.index')->instance()->projectCount);

        Livewire::actingAs($user->fresh())->test('workspace-switcher')->call('switchTo', null);

        Livewire::actingAs($user->fresh())
            ->test('projects.index')
            ->assertSee('Team roadmap')
            ->assertSee('Personal errands');
    }

    public function test_cannot_open_the_workspace_of_a_team_you_are_not_in(): void
    {
        $user = User::factory()->create();
        $otherTeam = $this->createTeam(User::factory()->create(), 'Other team');

        Livewire::actingAs($user)
            ->test('workspace-switcher')
            ->call('switchTo', $otherTeam->id)
            ->assertForbidden();

        $this->assertNull($user->fresh()->current_team_id);
    }

    public function test_leaving_the_team_falls_back_to_all_workspaces(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $team = $this->createTeam($owner, 'Design team');
        $team->members()->attach($member->id, ['role' => 'member']);
        $member->switchWorkspace($team->id);

        $team->members()->detach($member->id);

        $this->assertNull($member->fresh()->currentWorkspace());
    }

    public function test_new_projects_start_in_the_open_workspace_team(): void
    {
        $user = User::factory()->create();
        $team = $this->createTeam($user, 'Design team');
        $user->switchWorkspace($team->id);

        Livewire::actingAs($user->fresh())
            ->test('projects.form')
            ->assertSet('teamId', (string) $team->id);
    }

    private function createTeam(User $owner, string $name): Team
    {
        $team = Team::query()->create(['owner_id' => $owner->id, 'name' => $name]);
        $team->members()->attach($owner->id, ['role' => 'owner']);

        return $team;
    }

    private function createProject(User $owner, ?Team $team, string $name): Project
    {
        $project = $owner->projects()->create(['name' => $name, 'team_id' => $team?->id]);
        $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);

        return $project;
    }
}
