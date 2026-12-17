<?php

namespace Tests\Feature;

use App\Models\Cycle;
use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_gives_the_demo_user_a_team_with_sprint_history(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertGuest();
        $this->assertTrue(Auth::validate(['email' => DemoSeeder::EMAIL, 'password' => DemoSeeder::PASSWORD]));
        $this->assertTrue(User::query()->where('email', DemoSeeder::EMAIL)->sole()->hasVerifiedEmail());

        $team = Team::query()->sole();
        $this->assertSame(5, $team->members()->count());
        $this->assertSame(3, $team->projects()->count());
        $this->assertSame(1, $team->cycles()->where('status', 'active')->count());

        $completedSprint = Cycle::query()->where('name', 'Sprint 2')->sole();
        $completion = $completedSprint->snapshots()->where('snapshot_type', 'completion')->sole();
        $this->assertGreaterThan(0, $completion->completed_story_points);
        $this->assertSame($completion->total_story_points, $completion->completed_story_points);
        $this->assertSame(0, Task::query()->where('created_at', '>', now())->count());

        $blockedTask = Task::query()->whereNotNull('blocked_reason')->sole();
        $this->assertStringNotContainsString('<p>', $blockedTask->activities()->latest('id')->where('action', 'updated')->firstOrFail()->summary());
    }

    public function test_recent_demo_data_is_kept_and_old_demo_data_is_reset_without_touching_other_accounts(): void
    {
        $realUser = User::factory()->create();
        $realUser->projects()->create(['name' => 'Real project']);

        $this->seed(DemoSeeder::class);
        $demoProjectCount = Project::query()->count();
        $demoTaskCount = Task::query()->count();
        Team::query()->sole()->delete();

        $this->seed(DemoSeeder::class);
        $this->assertSame(0, Team::query()->count());

        $this->travel(7)->hours();
        $this->seed(DemoSeeder::class);

        $this->assertSame(1, Team::query()->count());
        $this->assertSame($demoProjectCount, Project::query()->count());
        $this->assertSame($demoTaskCount, Task::query()->count());
        $this->assertModelExists($realUser);
        $this->assertDatabaseHas('projects', ['user_id' => $realUser->id, 'name' => 'Real project']);
    }
}
