<?php

namespace Tests\Feature;

use App\Models\Cycle;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CronEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_cron_calls_need_the_shared_secret(): void
    {
        config(['services.cron.secret' => 'cron-secret-123']);

        $this->get('/cron/snapshot-cycles')->assertUnauthorized();
        $this->get('/cron/snapshot-cycles', ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
    }

    public function test_cron_is_closed_when_no_secret_is_configured(): void
    {
        config(['services.cron.secret' => null]);

        $this->get('/cron/snapshot-cycles', ['Authorization' => 'Bearer '])->assertUnauthorized();
    }

    public function test_unknown_cron_tasks_are_not_found(): void
    {
        config(['services.cron.secret' => 'cron-secret-123']);

        $this->get('/cron/drop-everything', ['Authorization' => 'Bearer cron-secret-123'])->assertNotFound();
    }

    public function test_cron_runs_the_scheduled_command(): void
    {
        config(['services.cron.secret' => 'cron-secret-123']);
        $owner = User::factory()->create();
        $project = $owner->projects()->create(['name' => 'Cron project']);
        $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);
        $cycle = $project->cycles()->create([
            'name' => 'Sprint 1',
            'start_date' => today()->subDays(3),
            'end_date' => today()->addDays(10),
            'status' => 'active',
        ]);

        $this->get('/cron/snapshot-cycles', ['Authorization' => 'Bearer cron-secret-123'])
            ->assertOk()
            ->assertJson(['task' => 'snapshot-cycles', 'exit_code' => 0]);

        $this->assertTrue(Cycle::query()->findOrFail($cycle->id)->snapshots()->exists());
    }

    public function test_demo_refresh_is_skipped_unless_demo_data_is_enabled(): void
    {
        config(['services.cron.secret' => 'cron-secret-123', 'services.cron.demo_data' => false]);

        $this->get('/cron/refresh-demo', ['Authorization' => 'Bearer cron-secret-123'])
            ->assertOk()
            ->assertJson(['skipped' => true]);

        $this->assertDatabaseCount('users', 0);
    }
}
