<?php

use App\Enums\StatusCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stores what each workflow column means, so review and blocked rules keep
 * working when a column is renamed. Existing columns are categorised from
 * their current names, which is how the rules behaved before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_statuses', function (Blueprint $table): void {
            $table->string('category', 20)->default(StatusCategory::InProgress->value)->after('name');
        });

        DB::table('project_statuses')
            ->select(['id', 'name', 'is_complete'])
            ->orderBy('id')
            ->chunkById(500, function ($statuses): void {
                foreach ($statuses as $status) {
                    DB::table('project_statuses')
                        ->where('id', $status->id)
                        ->update(['category' => StatusCategory::guessFromName($status->name, (bool) $status->is_complete)->value]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('project_statuses', function (Blueprint $table): void {
            $table->dropColumn('category');
        });
    }
};
