<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A daily update a member posted to their team, drafted from their tasks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_check_ins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('posted_on');
            $table->text('body');
            $table->timestamps();

            $table->unique(['team_id', 'user_id', 'posted_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_check_ins');
    }
};
