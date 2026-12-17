<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use App\Support\CheckIn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CheckInTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_check_in_is_written_from_what_someone_finished_is_doing_and_is_stuck_on(): void
    {
        [$team, $owner, $sara, $project] = $this->teamWithProject();

        $this->travel(-3)->days();
        $old = $this->createTask($project, 'Pick a font', ['assignee_id' => $sara->id]);
        $this->actingAs($sara);
        $old->update(['project_status_id' => $this->statusNamed($project, 'Complete')->id]);
        $this->travelBack();

        $shipped = $this->createTask($project, 'Ship the hero section', ['assignee_id' => $sara->id]);
        $shipped->update(['project_status_id' => $this->statusNamed($project, 'Complete')->id]);
        $this->createTask($project, 'Write the pricing copy', ['assignee_id' => $sara->id, 'project_status_id' => $this->statusNamed($project, 'In Progress')->id]);
        $this->createTask($project, 'Fix the signup bug', ['assignee_id' => $sara->id, 'project_status_id' => $this->statusNamed($project, 'Blocked')->id, 'blocked_reason' => 'Waiting on API keys']);
        $waiting = $this->createTask($project, 'Launch the blog', ['assignee_id' => $sara->id, 'project_status_id' => $this->statusNamed($project, 'In Progress')->id]);
        $waiting->blockedBy()->attach($this->createTask($project, 'Approve the blog design')->id);
        $this->createTask($project, 'Someone else is on this', ['assignee_id' => $owner->id, 'project_status_id' => $this->statusNamed($project, 'In Progress')->id]);

        $checkIn = CheckIn::for($sara);

        $this->assertSame(['Ship the hero section'], $checkIn['done']->pluck('title')->all());
        $this->assertSame(['Write the pricing copy'], $checkIn['doing']->pluck('title')->all());
        $this->assertEqualsCanonicalizing(['Fix the signup bug', 'Launch the blog'], $checkIn['blocked']->pluck('title')->all());

        $text = CheckIn::asText($checkIn);
        $this->assertStringContainsString("Done since yesterday\n- ".$shipped->issueKey().' Ship the hero section', $text);
        $this->assertStringContainsString("Working on\n- ", $text);
        $this->assertStringContainsString('Blocked', $text);
    }

    public function test_the_dashboard_and_team_page_show_check_ins(): void
    {
        [$team, $owner, $sara, $project] = $this->teamWithProject();
        $this->createTask($project, 'Write the pricing copy', ['assignee_id' => $sara->id, 'project_status_id' => $this->statusNamed($project, 'In Progress')->id]);
        $sara->startFocus(25);

        Livewire::actingAs($sara)
            ->test('dashboard.index')
            ->assertSee('Your check-in')
            ->assertSee('Write the pricing copy')
            ->assertSee('Copy as text');

        Livewire::actingAs($sara)
            ->test('teams.pulse', ['team' => $team->id])
            ->assertSet('checkInBody', fn (string $body): bool => str_contains($body, 'Write the pricing copy'))
            ->call('postCheckIn')
            ->assertSee('Your update for today is posted.')
            ->set('checkInBody', 'Pricing copy is nearly there.')
            ->call('postCheckIn');

        $this->assertSame(1, $team->checkIns()->count());

        Livewire::actingAs($owner)
            ->test('teams.pulse', ['team' => $team->id])
            ->assertSee('Auto check-in')
            ->assertSee('Pricing copy is nearly there.')
            ->assertSee('1 of 2 teammates posted today')
            ->assertSee('Focusing · back in');
    }

    public function test_check_ins_leave_out_projects_the_viewer_cannot_open(): void
    {
        [$team, $owner, $sara, $project] = $this->teamWithProject();
        $private = $sara->projects()->create(['name' => 'Side project']);
        $private->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);
        $this->createTask($private, 'Secret side work', ['assignee_id' => $sara->id, 'project_status_id' => $this->statusNamed($private, 'In Progress')->id]);

        Livewire::actingAs($sara)
            ->test('teams.pulse', ['team' => $team->id])
            ->assertDontSee('Secret side work');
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

    private function statusNamed(Project $project, string $name): ProjectStatus
    {
        return $project->statuses()->where('name', $name)->firstOrFail();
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
