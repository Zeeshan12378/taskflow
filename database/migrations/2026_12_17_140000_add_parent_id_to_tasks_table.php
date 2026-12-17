<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Subtasks are ordinary tasks with a parent in the same project. Deleting a
 * task deletes its whole subtask tree.
 *
 * On SQLite, Laravel adds a foreign key by rebuilding the table, which drops
 * the triggers that validate task types and story points, so the column is
 * added with a plain ALTER TABLE there instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE tasks ADD COLUMN parent_id INTEGER NULL REFERENCES tasks(id) ON DELETE CASCADE');
            DB::statement('CREATE INDEX tasks_parent_id_index ON tasks (parent_id)');

            return;
        }

        Schema::table('tasks', function (Blueprint $table): void {
            $table->foreignId('parent_id')->nullable()->after('project_id')->constrained('tasks')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX tasks_parent_id_index');
            Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn('parent_id'));

            return;
        }

        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
