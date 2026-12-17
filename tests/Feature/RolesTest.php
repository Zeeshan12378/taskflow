<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_admin_can_add_a_viewer(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $team = $this->createTeam($owner);

        Livewire::actingAs($owner)
            ->test('teams.show', ['team' => $team->id])
            ->set('memberEmail', $viewer->email)
            ->set('memberRole', 'viewer')
            ->call('addMember')
            ->assertHasNoErrors();

        $this->assertSame(Role::Viewer, $team->fresh()->roleFor($viewer));
    }

    public function test_owner_role_cannot_be_handed_out(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $team = $this->createTeam($owner);

        Livewire::actingAs($owner)
            ->test('teams.show', ['team' => $team->id])
            ->set('memberEmail', $member->email)
            ->set('memberRole', 'owner')
            ->call('addMember')
            ->assertHasErrors('memberRole');
    }

    public function test_viewer_sees_the_board_without_edit_controls_and_cannot_move_tasks(): void
    {
        [$project, $viewer, $task] = $this->projectWithViewer();
        $doneStatus = $project->statuses()->where('name', 'Complete')->firstOrFail();

        Livewire::actingAs($viewer)
            ->test('projects.board', ['project' => $project->id])
            ->assertOk()
            ->assertSee($task->title)
            ->assertSet('canEditTasks', false)
            ->assertDontSee('Add task to To Do')
            ->call('moveTask', $task->id, $doneStatus->id)
            ->assertForbidden();

        $this->assertNotSame($doneStatus->id, $task->fresh()->project_status_id);
    }

    public function test_viewer_cannot_create_tasks(): void
    {
        [$project, $viewer] = $this->projectWithViewer();

        Livewire::actingAs($viewer)
            ->test('tasks.form', ['project' => $project->id])
            ->assertForbidden();
    }

    public function test_viewer_opens_a_task_read_only_but_can_comment(): void
    {
        [$project, $viewer, $task] = $this->projectWithViewer();

        Livewire::actingAs($viewer)
            ->test('tasks.form', ['project' => $project->id, 'task' => $task->id, 'modal' => true])
            ->assertOk()
            ->assertSet('readOnly', true)
            ->assertSee('view-only access')
            ->call('saveDetailField', 'priority')
            ->assertForbidden();

        Livewire::actingAs($viewer)
            ->test('tasks.discussion', ['projectId' => $project->id, 'taskId' => $task->id])
            ->set('commentBody', '<p>Looks good from here.</p>')
            ->call('addComment')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('task_comments', ['task_id' => $task->id, 'user_id' => $viewer->id]);
    }

    public function test_viewers_cannot_be_assigned_tasks(): void
    {
        [$project, $viewer, $task, $owner] = $this->projectWithViewer();

        $this->assertNotContains($viewer->id, $project->fresh()->assignableMemberIds());
        $this->assertContains($viewer->id, $project->fresh()->accessibleMemberIds());

        Livewire::actingAs($owner)
            ->test('tasks.form', ['project' => $project->id, 'task' => $task->id, 'modal' => true])
            ->set('assigneeId', (string) $viewer->id)
            ->call('saveDetailField', 'assigneeId')
            ->assertHasErrors('assigneeId');
    }

    public function test_the_higher_of_team_and_project_roles_applies(): void
    {
        [$project, $viewer] = $this->projectWithViewer();
        $project->members()->attach($viewer->id, ['role' => 'member']);

        $project = $project->fresh();

        $this->assertSame(Role::Member, $project->roleFor($viewer));
        $this->assertTrue($project->canEditTasks($viewer));
        $this->assertFalse($project->canManage($viewer));
        $this->assertNull($project->roleFor(User::factory()->create()));
    }

    /**
     * @return array{0: Project, 1: User, 2: Task, 3: User}
     */
    private function projectWithViewer(): array
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $team = $this->createTeam($owner);
        $team->members()->attach($viewer->id, ['role' => 'viewer']);

        $project = $owner->projects()->create(['name' => 'Shared project', 'team_id' => $team->id]);
        $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);

        $task = $project->tasks()->create([
            'user_id' => $owner->id,
            'project_status_id' => $project->statuses()->where('name', 'To Do')->firstOrFail()->id,
            'title' => 'Write the launch post',
            'priority' => 'medium',
        ]);

        return [$project, $viewer, $task, $owner];
    }

    private function createTeam(User $owner): Team
    {
        $team = Team::query()->create(['owner_id' => $owner->id, 'name' => 'Test team']);
        $team->members()->attach($owner->id, ['role' => 'owner']);

        return $team;
    }
}
