<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When someone waiting on a blocker last nudged its assignee, so a nudge is
 * sent at most once a day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('task_dependencies', function (Blueprint $table): void {
            $table->timestamp('nudged_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('task_dependencies', function (Blueprint $table): void {
            $table->dropColumn('nudged_at');
        });
    }
};
