<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('app:prepare-database {--demo : Load the demo workspace when it is missing}')]
#[Description('Run pending migrations safely when several instances start at once')]
class PrepareDatabase extends Command
{
    /**
     * Any fixed number works; every instance has to use the same one.
     */
    private const LOCK_ID = 7_401_337;

    public function handle(): int
    {
        $usesPostgres = DB::connection()->getDriverName() === 'pgsql';

        if ($usesPostgres) {
            DB::select('select pg_advisory_lock(?)', [self::LOCK_ID]);
        }

        try {
            $this->call('migrate', ['--force' => true]);

            if ($this->option('demo') && ! User::query()->where('email', DemoSeeder::EMAIL)->exists()) {
                $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
            }
        } finally {
            if ($usesPostgres) {
                DB::select('select pg_advisory_unlock(?)', [self::LOCK_ID]);
            }
        }

        return self::SUCCESS;
    }
}
