<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class TeamPulsePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_pulse_link_opens_the_current_team_or_asks_for_one(): void
    {
        [$team, $owner] = $this->teamWithProject();
        $loner = User::factory()->create();

        $this->actingAs($owner)->get(route('pulse'))->assertRedirect(route('teams.pulse', $team));
        $this->actingAs($owner)->get(route('teams.pulse', $team))->assertOk()->assertSee('Team pulse')->assertSee('Capacity check');
        $this->actingAs($loner)->get(route('pulse'))->assertRedirect(route('teams.index'));
        $this->actingAs($loner)->get(route('teams.pulse', $team))->assertNotFound();
    }

    public function test_a_waiting_teammate_can_nudge_the_blocker_owner_once_a_day(): void
    {
        [$team, $owner, $sara, $project] = $this->teamWithProject();
        $blocker = $this->createTask($project, 'Approve the design', ['assignee_id' => $owner->id]);
        $waiting = $this->createTask($project, 'Build the page', ['assignee_id' => $sara->id]);
        $waiting->blockedBy()->attach($blocker->id);
        $dependencyId = (int) DB::table('task_dependencies')->value('id');

        Livewire::actingAs($sara)
            ->test('teams.pulse', ['team' => $team->id])
            ->assertSee('Sara Khan')
            ->assertSee('waiting on Olivia Owner')
            ->call('nudge', $dependencyId)
            ->assertSee('Nudged Olivia Owner about '.$blocker->issueKey().'.')
            ->call('nudge', $dependencyId)
            ->assertSee('Olivia Owner was already nudged about this today.');

        $this->assertSame(['nudged'], $owner->notifications()->get()->pluck('data.kind')->all());

        Livewire::actingAs($owner)
            ->test('teams.pulse', ['team' => $team->id])
            ->assertSee('waiting on you')
            ->assertSee('Unblock');
    }

    public function test_kudos_go_to_a_teammate_and_count_this_week(): void
    {
        [$team, $owner, $sara] = $this->teamWithProject();

        Livewire::actingAs($sara)
            ->test('teams.pulse', ['team' => $team->id])
            ->set('kudosReceiverId', (string) $sara->id)
            ->set('kudosMessage', 'Me, myself')
            ->call('giveKudos')
            ->assertHasErrors(['kudosReceiverId'])
            ->set('kudosReceiverId', (string) $owner->id)
            ->set('kudosMessage', 'Caught the signup bug before launch.')
            ->call('giveKudos')
            ->assertHasNoErrors()
            ->assertSee('Kudos sent to Olivia Owner.')
            ->assertSee('Caught the signup bug before launch.');

        $this->assertSame(1, $team->kudos()->count());
    }

    public function test_moving_work_off_someone_over_capacity(): void
    {
        [$team, $owner, $sara, $project] = $this->teamWithProject();
        foreach (range(1, 9) as $number) {
            $this->createTask($project, 'Sara task '.$number, ['assignee_id' => $sara->id, 'story_points' => $number === 9 ? 5 : 1]);
        }
        $biggest = $project->tasks()->where('title', 'Sara task 9')->firstOrFail();

        Livewire::actingAs($owner)
            ->test('teams.pulse', ['team' => $team->id])
            ->assertSee('Sara Khan is over capacity.')
            ->assertSee('Sara task 9')
            ->call('moveSuggested', $biggest->id, $owner->id)
            ->assertSee('moved to Olivia Owner.');

        $this->assertSame($owner->id, $biggest->fresh()->assignee_id);
    }

    public function test_a_handoff_note_is_left_on_each_task_that_moves(): void
    {
        [$team, $owner, $sara, $project] = $this->teamWithProject();
        $task = $this->createTask($project, 'Write the pricing copy', ['assignee_id' => $sara->id]);

        Livewire::actingAs($sara)
            ->test('teams.pulse', ['team' => $team->id])
            ->set('awayUntil', today()->addDays(5)->toDateString())
            ->set('awayBackupId', (string) $owner->id)
            ->set('handoffNote', 'Draft is in the shared doc <b>v2</b>.')
            ->call('handOff')
            ->assertHasNoErrors();

        $comment = $task->comments()->firstOrFail();
        $this->assertSame($sara->id, $comment->user_id);
        $this->assertSame('<p><strong>Handoff note:</strong> Draft is in the shared doc &lt;b&gt;v2&lt;/b&gt;.</p>', $comment->body);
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
