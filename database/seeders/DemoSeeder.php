<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Demo data for the live Render + Neon demo only.
 *
 * Run once, from the Render Shell after the first deploy:
 *   php artisan db:seed --class=DemoSeeder
 *
 * Login: demo@taskflow.dev / demo12345
 * Change or remove this account before using TaskFlow for real work.
 * Safe to re-run: it finds the demo user/project instead of duplicating.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'demo@taskflow.dev'],
            [
                'name' => 'Demo User',
                'password' => Hash::make('demo12345'),
                'email_verified_at' => now(),
            ]
        );

        $team = Team::firstOrCreate(
            ['name' => 'TaskFlow Demo Team'],
            ['owner_id' => $user->id, 'description' => 'Demo team for the live demo.']
        );
        $team->members()->syncWithoutDetaching([$user->id => ['role' => 'owner']]);

        $project = Project::firstOrCreate(
            ['name' => 'Website Redesign'],
            [
                'user_id' => $user->id,
                'team_id' => $team->id,
                'description' => 'Demo project: redesign the marketing site, board, sprints and launch checklist.',
                'status' => 'active',
            ]
        );

        // Workflow columns. Created here (not assumed) so the seeder works
        // even if project creation does not auto-create them.
        if ($project->statuses()->count() === 0) {
            foreach (Project::DEFAULT_WORKFLOW_STATUSES as $status) {
                $project->statuses()->create($status);
            }
        }
        $statuses = $project->statuses()->orderBy('position')->get()->keyBy('name');

        $tasks = [
            // title, type, priority, story points, status, due in days
            ['Design new landing page hero', 'feature', 'high', 5, 'To Do', 7],
            ['Fix login redirect after password reset', 'bug', 'urgent', 3, 'In Progress', 2],
            ['Build project board drag-and-drop', 'feature', 'high', 8, 'In Progress', 5],
            ['Write API docs for tasks endpoint', 'task', 'medium', 3, 'To Do', 10],
            ['Add sprint velocity chart to reports', 'feature', 'medium', 5, 'Verify', 4],
            ['Fix board cards overlapping on mobile', 'bug', 'medium', 2, 'Verify', 3],
            ['Set up staging deploy on Render', 'task', 'high', 3, 'Complete', -1],
            ['Add demo data seeder', 'task', 'low', 2, 'Complete', -2],
            ['Old homepage banner is still live', 'bug', 'low', 1, 'Blocked', 6],
        ];

        foreach ($tasks as [$title, $type, $priority, $points, $status, $dueInDays]) {
            Task::firstOrCreate(
                ['project_id' => $project->id, 'title' => $title],
                [
                    'user_id' => $user->id,
                    'assignee_id' => $user->id,
                    'project_status_id' => $statuses[$status]->id,
                    'type' => $type,
                    'priority' => $priority,
                    'story_points' => $points,
                    'description' => 'Demo task created by DemoSeeder.',
                    'due_date' => now()->addDays($dueInDays)->toDateString(),
                ]
            );
        }
    }
}
