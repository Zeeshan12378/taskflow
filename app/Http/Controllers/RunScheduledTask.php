<?php

namespace App\Http\Controllers;

use Database\Seeders\DemoSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

/**
 * Runs one scheduled job when Vercel Cron calls it. Serverless hosts have no
 * long-running `schedule:run`, so each job gets its own cron entry in vercel.json.
 */
class RunScheduledTask extends Controller
{
    /**
     * Cron path segment => Artisan command and arguments.
     *
     * @var array<string, array{0: string, 1: array<string, mixed>}>
     */
    public const TASKS = [
        'snapshot-cycles' => ['cycles:snapshot-active', []],
        'generate-recurring-tasks' => ['tasks:generate-recurring', []],
        'refresh-demo' => ['db:seed', ['--class' => DemoSeeder::class, '--force' => true]],
    ];

    public function __invoke(Request $request, string $task): JsonResponse
    {
        $secret = (string) config('services.cron.secret');

        abort_if($secret === '' || ! hash_equals('Bearer '.$secret, (string) $request->header('Authorization')), 401);
        abort_unless(array_key_exists($task, self::TASKS), 404);

        if ($task === 'refresh-demo' && ! config('services.cron.demo_data')) {
            return response()->json(['task' => $task, 'skipped' => true]);
        }

        [$command, $arguments] = self::TASKS[$task];
        $exitCode = Artisan::call($command, $arguments);

        return response()->json(['task' => $task, 'exit_code' => $exitCode], $exitCode === 0 ? 200 : 500);
    }
}
