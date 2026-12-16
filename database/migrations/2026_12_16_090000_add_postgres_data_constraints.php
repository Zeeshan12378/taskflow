<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gives PostgreSQL the same data rules that SQLite enforces with triggers.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE tasks ADD CONSTRAINT tasks_story_points_scale_check CHECK (story_points IN (1, 2, 3, 5, 8, 13, 21))');
        DB::statement("ALTER TABLE cycles ADD CONSTRAINT cycles_status_check CHECK (status IN ('planned', 'active', 'completed'))");
        DB::statement('ALTER TABLE cycles ADD CONSTRAINT cycles_single_owner_check CHECK ((team_id IS NULL) <> (project_id IS NULL))');
        DB::statement("CREATE UNIQUE INDEX cycles_one_active_per_team ON cycles (team_id) WHERE status = 'active'");
        DB::statement("CREATE UNIQUE INDEX cycles_one_active_per_project ON cycles (project_id) WHERE status = 'active'");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS cycles_one_active_per_project');
        DB::statement('DROP INDEX IF EXISTS cycles_one_active_per_team');
        DB::statement('ALTER TABLE cycles DROP CONSTRAINT IF EXISTS cycles_single_owner_check');
        DB::statement('ALTER TABLE cycles DROP CONSTRAINT IF EXISTS cycles_status_check');
        DB::statement('ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_story_points_scale_check');
    }
};
