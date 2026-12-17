<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Handoff mode: someone going away names the day they are back and a
 * teammate who covers their open work meanwhile.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->date('away_until')->nullable();
        });

        // Adding a foreign key through Schema rebuilds the table on SQLite, so add the column directly there.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE users ADD COLUMN away_backup_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL');

            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('away_backup_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('away_backup_id');
            });
        } else {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('away_backup_id');
            });
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('away_until');
        });
    }
};
