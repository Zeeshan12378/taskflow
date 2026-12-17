<?php

use App\Models\Project;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jira-style task keys such as WEB-12: a short key per project and a number
 * per task that counts up inside its project. Existing tasks are numbered in
 * the order they were created.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->string('key', 10)->nullable()->after('name');
            $table->unsignedInteger('next_task_number')->default(1)->after('key');
        });

        Schema::table('tasks', function (Blueprint $table): void {
            $table->unsignedInteger('number')->nullable()->after('project_id');
        });

        DB::table('projects')->orderBy('id')->select(['id', 'name'])->each(function (object $project): void {
            $number = 0;

            DB::table('tasks')->where('project_id', $project->id)->orderBy('id')->pluck('id')
                ->each(function (int $taskId) use (&$number): void {
                    DB::table('tasks')->where('id', $taskId)->update(['number' => ++$number]);
                });

            DB::table('projects')->where('id', $project->id)->update([
                'key' => Project::suggestKey($project->name),
                'next_task_number' => $number + 1,
            ]);
        });

        Schema::table('tasks', function (Blueprint $table): void {
            $table->unique(['project_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropUnique(['project_id', 'number']);
            $table->dropColumn('number');
        });

        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn(['key', 'next_task_number']);
        });
    }
};
