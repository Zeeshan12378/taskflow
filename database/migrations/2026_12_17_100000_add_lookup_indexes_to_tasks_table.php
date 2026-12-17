<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for lookups that do not start from a project: a sprint's tasks, a
 * person's assigned and review queues, and due-date windows inside a project.
 * Postgres does not index foreign keys on its own, so these also keep deleting
 * a user or a sprint from scanning the whole tasks table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->index('cycle_id');
            $table->index('assignee_id');
            $table->index('reviewer_id');
            $table->index(['project_id', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropIndex(['cycle_id']);
            $table->dropIndex(['assignee_id']);
            $table->dropIndex(['reviewer_id']);
            $table->dropIndex(['project_id', 'due_date']);
        });
    }
};
