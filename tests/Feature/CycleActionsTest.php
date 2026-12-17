<?php

namespace Tests\Feature;

use App\Actions\Cycles\CompleteCycle;
use App\Actions\Cycles\PlanCycle;
use App\Actions\Cycles\StartCycle;
use App\Enums\CycleStartResult;
use App\Models\Cycle;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CycleActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_planning_refuses_dates_that_overlap_a_sprint_of_the_same_owner(): void
    {
        $team = Team::factory()->create();
        $otherTeam = Team::factory()->create();
        $planCycle = app(PlanCycle::class);

        $first = $planCycle->handle($team, 'Sprint 1', '  Ship onboarding  ', today()->toDateString(), today()->addDays(13)->toDateString());
        $overlapping = $planCycle->handle($team, 'Sprint 2', null, today()->addDays(7)->toDateString(), today()->addDays(20)->toDateString());
        $otherOwner = $planCycle->handle($otherTeam, 'Sprint 1', null, today()->toDateString(), today()->addDays(13)->toDateString());

        $this->assertSame('Ship onboarding', $first?->goal);
        $this->assertNull($overlapping);
        $this->assertNotNull($otherOwner);
        $this->assertSame(1, $team->cycles()->count());
    }

    public function test_starting_a_sprint_records_a_start_snapshot(): void
    {
        $project = $this->createProject();
        $cycle = $this->createCycle($project, 'Sprint 1');

        $result = app(StartCycle::class)->handle($project, $cycle, 'Launch beta');

        $this->assertSame(CycleStartResult::Started, $result);
        $this->assertSame('active', $cycle->fresh()->status);
        $this->assertSame('Launch beta', $cycle->fresh()->goal);
        $this->assertTrue($cycle->snapshots()->where('snapshot_type', 'start')->exists());
    }

    public function test_starting_refuses_ended_sprints_and_a_second_active_sprint(): void
    {
        $project = $this->createProject();
        $ended = $this->createCycle($project, 'Old sprint', today()->subDays(20), today()->subDays(7));
        $this->createCycle($project, 'Current sprint', today()->subDays(6), today()->addDays(7))->update(['status' => 'active']);
        $next = $this->createCycle($project, 'Next sprint', today()->addDays(8), today()->addDays(21));
        $startCycle = app(StartCycle::class);

        $this->assertSame(CycleStartResult::AlreadyEnded, $startCycle->handle($project, $ended, 'Goal'));
        $this->assertSame(CycleStartResult::AnotherCycleActive, $startCycle->handle($project, $next, 'Goal'));
        $this->assertSame('planned', $next->fresh()->status);
    }

    public function test_completing_a_sprint_rolls_only_open_tasks_into_the_chosen_sprint(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProject($owner);
        $active = $this->createCycle($project, 'Sprint 1', today()->subDays(13), today());
        $active->update(['status' => 'active']);
        $next = $this->createCycle($project, 'Sprint 2', today()->addDay(), today()->addDays(14));
        $this->createCycle($project, 'Missed sprint', today()->subDays(40), today()->subDays(27));
        $openTask = $this->createTask($project, $owner, $active, 'To Do');
        $doneTask = $this->createTask($project, $owner, $active, 'Complete');
        $completeCycle = app(CompleteCycle::class);

        $this->assertSame([$next->id], $completeCycle->rolloverCycleIds($project, $active));

        $moved = $completeCycle->handle($active, $next->id);

        $this->assertSame(1, $moved);
        $this->assertSame($next->id, $openTask->fresh()->cycle_id);
        $this->assertSame($active->id, $doneTask->fresh()->cycle_id);
        $this->assertSame('completed', $active->fresh()->status);
        $this->assertTrue($active->snapshots()->where('snapshot_type', 'completion')->exists());
    }

    private function createProject(?User $owner = null): Project
    {
        $owner ??= User::factory()->create();
        $project = $owner->projects()->create(['name' => 'Sprint actions']);
        $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);

        return $project;
    }

    private function createCycle(Project $project, string $name, mixed $start = null, mixed $end = null): Cycle
    {
        return $project->cycles()->create([
            'name' => $name,
            'start_date' => $start ?? today(),
            'end_date' => $end ?? today()->addDays(13),
        ]);
    }

    private function createTask(Project $project, User $reporter, Cycle $cycle, string $statusName): Task
    {
        return $project->tasks()->create([
            'user_id' => $reporter->id,
            'project_status_id' => $project->statuses()->where('name', $statusName)->value('id'),
            'cycle_id' => $cycle->id,
            'title' => 'Task in '.$statusName,
            'type' => 'task',
            'priority' => 'medium',
        ]);
    }
}
