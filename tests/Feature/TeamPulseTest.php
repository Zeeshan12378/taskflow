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

class TeamPulseTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_with_too_many_open_tasks_are_flagged_before_more_work_lands_on_them(): void
    {
        [$team, $owner, $sara, $project] = $this->teamWithProject();

        foreach (range(1, TeamPulse::OPEN_TASK_LIMIT) as $number) {
            $this->createTask($project, 'Task '.$number, ['assignee_id' => $sara->id]);
        }

        $this->assertNull(TeamPulse::capacityWarning($sara));

        $this->createTask($project, 'One more', ['assignee_id' => $sara->id]);

        $this->assertStringContainsString('Sara Khan already has 9 open tasks', (string) TeamPulse::capacityWarning($sara));

        Livewire::actingAs($owner)
            ->test('tasks.form', ['project' => $project->id])
            ->set('assigneeId', (string) $sara->id)
            ->assertSee('Sara Khan already has 9 open tasks');

        Livewire::actingAs($owner)
            ->test('teams.show', ['team' => $team->id])
            ->assertSee('At capacity');
    }

    public function test_points_due_this_week_count_towards_capacity(): void
    {
        [, , $sara, $project] = $this->teamWithProject();
        $this->createTask($project, 'Big one', ['assignee_id' => $sara->id, 'story_points' => 8, 'due_date' => today()->addDays(2)]);
        $this->createTask($project, 'Another', ['assignee_id' => $sara->id, 'story_points' => 8, 'due_date' => today()->addDays(5)]);
        $this->createTask($project, 'Later', ['assignee_id' => $sara->id, 'story_points' => 8, 'due_date' => today()->addDays(20)]);

        $load = TeamPulse::workloadFor([$sara->id])[$sara->id];

        $this->assertSame(16, $load['week_points']);
        $this->assertTrue($load['busy']);
    }

    public function test_quiet_credit_counts_reviews_helpful_comments_and_unblocks(): void
    {
        [$team, $owner, $sara, $project] = $this->teamWithProject();
        $complete = $project->statuses()->where('name', 'Complete')->firstOrFail();
        $reviewed = $this->createTask($project, 'Owner work', ['assignee_id' => $owner->id, 'reviewer_id' => $sara->id]);
        $blocker = $this->createTask($project, 'Sara blocker', ['assignee_id' => $sara->id]);
        $waiting = $this->createTask($project, 'Owner waits', ['assignee_id' => $owner->id]);
        $waiting->blockedBy()->attach($blocker->id);

        $this->actingAs($sara);
        $reviewed->update(['project_status_id' => $complete->id]);
        $blocker->update(['project_status_id' => $complete->id]);
        Livewire::test('tasks.discussion', ['projectId' => $project->id, 'taskId' => $waiting->id])
            ->set('commentBody', '<p>Happy to pair on this.</p>')
            ->call('addComment');

        $credit = TeamPulse::quietCredit($team)->firstWhere('user.id', $sara->id);

        $this->assertSame(1, $credit['reviews']);
        $this->assertSame(1, $credit['helpful_comments']);
        $this->assertSame(1, $credit['unblocks']);

        Livewire::actingAs($owner)
            ->test('teams.pulse', ['team' => $team->id])
            ->assertSee('Quiet credit')
            ->assertSee('1 review · 1 comment · 1 unblock');
    }

    public function test_open_blockers_show_how_long_the_task_has_been_waiting(): void
    {
        [, $owner, , $project] = $this->teamWithProject();
        $blocker = $this->createTask($project, 'Design');
        $waiting = $this->createTask($project, 'Build');
        $this->travel(-4)->days();
        $waiting->blockedBy()->attach($blocker->id);
        $this->travelBack();

        Livewire::actingAs($owner)
            ->test('tasks.dependencies', ['projectId' => $project->id, 'taskId' => $waiting->id])
            ->assertSee('waiting 4 days');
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
