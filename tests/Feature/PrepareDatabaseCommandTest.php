<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrepareDatabaseCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_loads_the_demo_workspace_only_once(): void
    {
        $this->artisan('app:prepare-database', ['--demo' => true])->assertSuccessful();
        $this->artisan('app:prepare-database', ['--demo' => true])->assertSuccessful();

        $this->assertSame(1, User::query()->where('email', DemoSeeder::EMAIL)->count());
    }

    public function test_it_skips_the_demo_workspace_without_the_flag(): void
    {
        $this->artisan('app:prepare-database')->assertSuccessful();

        $this->assertDatabaseMissing('users', ['email' => DemoSeeder::EMAIL]);
    }
}
