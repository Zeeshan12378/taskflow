<?php

namespace Database\Seeders;

use App\Actions\Tasks\NotifyTaskParticipants;
use App\Events\TaskActivityRecorded;
use App\Models\Cycle;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

/**
 * Builds a demo team with five weeks of realistic work.
 *
 * docker/entrypoint.sh runs this on every start when DEMO_DATA=true. Demo data
 * younger than RESET_AFTER_HOURS is kept; older data is rebuilt, which also
 * undoes anything visitors changed. Other accounts and their projects are
 * never touched.
 *
 * Login: demo@orbitask.dev / demo12345
 */
class DemoSeeder extends Seeder
{
    public const EMAIL = 'demo@orbitask.dev';

    public const PASSWORD = 'demo12345';

    private const RESET_AFTER_HOURS = 6;

    /** @var array<string, array{name: string, email: string, role: string}> */
    private const PEOPLE = [
        'demo' => ['name' => 'Demo User', 'email' => self::EMAIL, 'role' => 'owner'],
        'ayesha' => ['name' => 'Ayesha Khan', 'email' => 'ayesha.demo@orbitask.dev', 'role' => 'admin'],
        'bilal' => ['name' => 'Bilal Ahmed', 'email' => 'bilal.demo@orbitask.dev', 'role' => 'member'],
        'sara' => ['name' => 'Sara Malik', 'email' => 'sara.demo@orbitask.dev', 'role' => 'member'],
        'hamza' => ['name' => 'Hamza Raza', 'email' => 'hamza.demo@orbitask.dev', 'role' => 'member'],
    ];

    /**
     * Start and end are days from today.
     *
     * @var array<int, array{start: int, end: int, status: string, goal: string}>
     */
    private const SPRINTS = [
        1 => ['start' => -35, 'end' => -22, 'status' => 'completed', 'goal' => 'Agree the new look and set up the foundations.'],
        2 => ['start' => -21, 'end' => -8, 'status' => 'completed', 'goal' => 'Ship the new homepage and mobile sign-in.'],
        3 => ['start' => -7, 'end' => 6, 'status' => 'active', 'goal' => 'Let customers pay invoices online and release the mobile beta.'],
        4 => ['start' => 7, 'end' => 20, 'status' => 'planned', 'goal' => 'Public launch and first customer feedback.'],
    ];

    /** @var array<string, string> */
    private const PROJECTS = [
        'Website Redesign' => 'A faster, clearer marketing site that turns visitors into sign-ups.',
        'Mobile App' => 'The first iOS and Android release for customers on the move.',
        'Customer Portal' => 'One place for customers to see invoices, pay online and get support.',
    ];

    /**
     * Project, title, type, priority, points, assignee, sprint, column,
     * days since it reached that column, due in days.
     *
     * @var array<int, array{string, string, string, string, int, string, ?int, string, int|float, ?int}>
     */
    private const TASKS = [
        ['Website Redesign', 'Audit the current site and page speed', 'task', 'high', 3, 'sara', 1, 'Complete', 32, -31],
        ['Website Redesign', 'Create the colour and typography guide', 'feature', 'high', 5, 'ayesha', 1, 'Complete', 29, -28],
        ['Mobile App', 'Choose the mobile framework', 'task', 'high', 3, 'hamza', 1, 'Complete', 30, -30],
        ['Mobile App', 'Set up builds for iOS and Android', 'task', 'medium', 5, 'hamza', 1, 'Complete', 25, -24],
        ['Customer Portal', 'Interview five customers about billing', 'task', 'high', 5, 'demo', 1, 'Complete', 26, -25],
        ['Customer Portal', 'Design the invoice database tables', 'feature', 'high', 5, 'bilal', 1, 'Complete', 24, -23],

        ['Website Redesign', 'Build the new homepage hero', 'feature', 'high', 5, 'ayesha', 2, 'Complete', 17, -16],
        ['Website Redesign', 'Write pricing page copy', 'task', 'medium', 3, 'sara', 2, 'Complete', 14, -14],
        ['Website Redesign', 'Menu does not close on small phones', 'bug', 'high', 2, 'bilal', 2, 'Complete', 12, -12],
        ['Mobile App', 'Sign in with email', 'feature', 'high', 8, 'hamza', 2, 'Complete', 11, -10],
        ['Mobile App', 'Design the empty and error screens', 'feature', 'medium', 3, 'ayesha', 2, 'Complete', 13, -12],
        ['Customer Portal', 'Show the list of invoices', 'feature', 'high', 8, 'bilal', 2, 'Complete', 10, -9],
        ['Customer Portal', 'Invoice totals are rounded wrongly', 'bug', 'urgent', 3, 'demo', 2, 'Complete', 9, -9],

        ['Website Redesign', 'Add customer stories section', 'feature', 'medium', 5, 'ayesha', 3, 'Complete', 4, -3],
        ['Customer Portal', 'Download an invoice as PDF', 'feature', 'high', 5, 'bilal', 3, 'Complete', 3, -2],
        ['Mobile App', 'App crashes when the network drops', 'bug', 'urgent', 3, 'hamza', 3, 'Complete', 1.5, -1],
        ['Website Redesign', 'Improve page speed on mobile', 'task', 'high', 5, 'sara', 3, 'Verify', 0.6, 1],
        ['Mobile App', 'Push notifications for new invoices', 'feature', 'high', 5, 'demo', 3, 'Verify', 0.9, 2],
        ['Customer Portal', 'Pay an invoice by card', 'feature', 'urgent', 8, 'demo', 3, 'In Progress', 2, 3],
        ['Mobile App', 'Invite beta testers', 'task', 'medium', 2, 'sara', 3, 'In Progress', 1, 4],
        ['Website Redesign', 'Contact form sends duplicate emails', 'bug', 'high', 2, 'demo', 3, 'In Progress', 1.2, -1],
        ['Customer Portal', 'Email a receipt after payment', 'feature', 'medium', 3, 'bilal', 3, 'Blocked', 1, 5],
        ['Customer Portal', 'Show a clear message when a card is declined', 'feature', 'high', 3, 'demo', 3, 'To Do', 5, 5],
        ['Mobile App', 'Prepare app store screenshots', 'task', 'medium', 3, 'ayesha', 3, 'To Do', 4, 6],

        ['Website Redesign', 'Set up redirects from old pages', 'task', 'high', 3, 'bilal', 4, 'To Do', 4, 10],
        ['Website Redesign', 'Launch checklist and go live', 'task', 'urgent', 5, 'demo', 4, 'To Do', 4, 14],
        ['Mobile App', 'Dark mode', 'feature', 'low', 5, 'hamza', null, 'To Do', 15, null],
        ['Customer Portal', 'Support chat inside the portal', 'feature', 'medium', 8, 'sara', null, 'To Do', 12, null],
        ['Customer Portal', 'Export invoices to a spreadsheet', 'feature', 'low', 3, 'bilal', null, 'To Do', 9, null],
    ];

    /**
     * Task title, author, days ago, text.
     *
     * @var array<int, array{string, string, int|float, string}>
     */
    private const COMMENTS = [
        ['Build the new homepage hero', 'sara', 18, 'The shorter headline tested much better. Let us go with that one.'],
        ['Invoice totals are rounded wrongly', 'bilal', 9.4, 'Found it: we rounded each line before adding them up. Fix is ready to check.'],
        ['Pay an invoice by card', 'bilal', 1.8, 'The test payments work. Next is handling a card that gets declined.'],
        ['Pay an invoice by card', 'ayesha', 0.7, 'I added the final design for the payment button to the description.'],
        ['Improve page speed on mobile', 'sara', 0.5, 'Homepage now loads in 1.4 seconds, down from 4.2. Ready for review.'],
        ['Email a receipt after payment', 'bilal', 0.9, 'Waiting for the finance team to approve the receipt wording.'],
        ['Contact form sends duplicate emails', 'hamza', 0.4, 'I can repeat this by double-clicking Send.'],
    ];

    /** @var array<int, array{at: CarbonImmutable, run: Closure}> */
    private array $events = [];

    public function run(): void
    {
        $demoIsFresh = User::query()
            ->where('email', self::EMAIL)
            ->where('created_at', '>', now()->subHours(self::RESET_AFTER_HOURS))
            ->exists();

        if ($demoIsFresh) {
            return;
        }

        $previousTestNow = Carbon::getTestNow();

        try {
            // Notifications are sent inline below, at each step's backdated time, instead of after commit.
            Event::fakeFor(fn () => DB::transaction(function (): void {
                $this->removeDemoData();
                $this->createDemoData();
            }), [TaskActivityRecorded::class]);
        } finally {
            Carbon::setTestNow($previousTestNow);
            Auth::forgetUser();
        }
    }

    private function removeDemoData(): void
    {
        $emails = array_column(self::PEOPLE, 'email');
        // Demo accounts from before the Orbitasks rename used the taskflow.dev domain.
        $legacyEmails = str_replace('@orbitask.dev', '@taskflow.dev', $emails);
        $userIds = User::query()->whereIn('email', [...$emails, ...$legacyEmails])->pluck('id');

        DB::table('notifications')->where('notifiable_type', User::class)->whereIn('notifiable_id', $userIds)->delete();
        Project::query()->whereIn('user_id', $userIds)->get()->each->delete();
        Team::query()->whereIn('owner_id', $userIds)->get()->each->delete();
        User::query()->whereKey($userIds)->get()->each->delete();
    }

    private function createDemoData(): void
    {
        $now = CarbonImmutable::now();
        $password = Hash::make(self::PASSWORD);

        $people = collect(self::PEOPLE)->map(fn (array $person): User => User::query()->forceCreate([
            'name' => $person['name'],
            'email' => $person['email'],
            'password' => $password,
            'email_verified_at' => $now,
        ]));

        Carbon::setTestNow($now->subDays(38));

        $team = Team::query()->create([
            'owner_id' => $people['demo']->id,
            'name' => 'Northwind Product Team',
            'description' => 'Design, engineering and support working on one roadmap.',
        ]);
        $team->members()->attach($people->mapWithKeys(
            fn (User $person, string $key): array => [$person->id => ['role' => self::PEOPLE[$key]['role']]],
        )->all());

        $projects = collect(self::PROJECTS)->map(function (string $description, string $name) use ($people, $team): Project {
            $project = Project::query()->create([
                'user_id' => $people['demo']->id,
                'team_id' => $team->id,
                'name' => $name,
                'description' => $description,
                'status' => 'active',
            ]);

            if ($project->statuses()->doesntExist()) {
                $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);
            }

            return $project;
        });

        $sprints = collect(self::SPRINTS)->map(fn (array $sprint, int $number): Cycle => $team->cycles()->create([
            'name' => "Sprint {$number}",
            'goal' => $sprint['goal'],
            'start_date' => $now->addDays($sprint['start'])->toDateString(),
            'end_date' => $now->addDays($sprint['end'])->toDateString(),
            'status' => 'planned',
        ]));

        $this->events = [];

        foreach (self::SPRINTS as $number => $sprint) {
            $this->planSprint($now, $sprints[$number], $sprint);
        }

        $tasks = [];

        foreach (self::TASKS as $row) {
            $this->planTask($now, $row, $people->all(), $projects[$row[0]], $row[6] === null ? null : $sprints[$row[6]], $tasks);
        }

        foreach (self::COMMENTS as [$title, $author, $daysAgo, $body]) {
            $this->at($now, $daysAgo, function () use (&$tasks, $people, $title, $author, $body): void {
                Auth::setUser($people[$author]);
                $task = $tasks[$title];
                $task->comments()->create(['user_id' => $people[$author]->id, 'body' => "<p>{$body}</p>"]);
                $task->recordActivity('commented');
            });
        }

        usort($this->events, fn (array $first, array $second): int => $first['at'] <=> $second['at']);

        $notifyTaskParticipants = app(NotifyTaskParticipants::class);

        foreach ($this->events as $event) {
            Carbon::setTestNow($event['at']);
            $lastActivityId = (int) TaskActivity::query()->max('id');
            $event['run']();

            TaskActivity::query()
                ->where('id', '>', $lastActivityId)
                ->orderBy('id')
                ->each(fn (TaskActivity $activity) => $notifyTaskParticipants->handle($activity));
        }

        DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->whereIn('notifiable_id', $people->pluck('id'))
            ->where('created_at', '<', $now->subDays(2))
            ->update(['read_at' => $now->subDays(2)]);
    }

    /** @param array{start: int, end: int, status: string, goal: string} $sprint */
    private function planSprint(CarbonImmutable $now, Cycle $cycle, array $sprint): void
    {
        if ($sprint['status'] === 'planned') {
            return;
        }

        $this->at($now, -$sprint['start'], function () use ($cycle): void {
            $cycle->update(['status' => 'active', 'started_at' => now()]);
            $cycle->recordSnapshot(today(), 'start');
        });

        for ($day = $sprint['start']; $day <= min($sprint['end'], -1); $day++) {
            $this->at($now, -$day - 0.01, fn () => $cycle->recordSnapshot(today(), 'daily'));
        }

        if ($sprint['status'] === 'completed') {
            $this->at($now, -$sprint['end'] - 0.02, function () use ($cycle): void {
                $cycle->recordSnapshot(today(), 'completion');
                $cycle->update(['status' => 'completed', 'completed_at' => now()]);
            });
        }
    }

    /**
     * @param  array{string, string, string, string, int, string, ?int, string, float, ?int}  $row
     * @param  array<string, User>  $people
     * @param  array<string, Task>  $tasks
     */
    private function planTask(CarbonImmutable $now, array $row, array $people, Project $project, ?Cycle $cycle, array &$tasks): void
    {
        [, $title, $type, $priority, $points, $assignee, $sprint, $column, $daysAgo, $dueInDays] = $row;

        $statusIds = $project->statuses()->pluck('id', 'name');
        $reporter = $assignee === 'ayesha' ? 'demo' : 'ayesha';
        $reviewer = $assignee === 'demo' ? 'ayesha' : 'demo';
        $workDays = $points * 0.35 + 0.5;
        $sprintStart = $sprint === null ? 0 : max(0, -self::SPRINTS[$sprint]['start']);
        $createdDaysAgo = $column === 'To Do' ? $daysAgo : max($daysAgo + $workDays + 0.5, $sprintStart + 0.5);

        $this->at($now, $createdDaysAgo, function () use (&$tasks, $project, $people, $reporter, $assignee, $cycle, $statusIds, $title, $type, $priority, $points, $dueInDays, $now): void {
            Auth::setUser($people[$reporter]);
            $tasks[$title] = $project->tasks()->create([
                'user_id' => $people[$reporter]->id,
                'assignee_id' => $people[$assignee]->id,
                'cycle_id' => $cycle?->id,
                'project_status_id' => $statusIds['To Do'],
                'title' => $title,
                'type' => $type,
                'priority' => $priority,
                'story_points' => $points,
                'due_date' => $dueInDays === null ? null : $now->addDays($dueInDays)->toDateString(),
                'description' => $this->description($type),
                'checklist' => $this->checklist($title),
            ]);
        });

        if ($column === 'To Do') {
            return;
        }

        $move = function (string $to, string $actor, float $when, array $changes = []) use ($now, &$tasks, $title, $people, $statusIds): void {
            $this->at($now, $when, function () use (&$tasks, $title, $people, $actor, $statusIds, $to, $changes): void {
                Auth::setUser($people[$actor]);
                $tasks[$title]->update(['project_status_id' => $statusIds[$to], ...$changes]);
            });
        };

        $move('In Progress', $assignee, $column === 'In Progress' ? $daysAgo : $daysAgo + $workDays);

        if ($column === 'Verify' || $column === 'Complete') {
            $move('Verify', $assignee, $column === 'Verify' ? $daysAgo : $daysAgo + 0.3, ['reviewer_id' => $people[$reviewer]->id]);
        }

        if ($column === 'Complete') {
            $move('Complete', $reviewer, $daysAgo);
        }

        if ($column === 'Blocked') {
            $move('Blocked', $assignee, $daysAgo, ['blocked_reason' => '<p>Waiting for finance to approve the receipt wording.</p>']);
        }
    }

    private function at(CarbonImmutable $now, float $daysAgo, Closure $run): void
    {
        $this->events[] = ['at' => $now->subMinutes((int) round($daysAgo * 1440)), 'run' => $run];
    }

    private function description(string $type): string
    {
        return match ($type) {
            'bug' => '<p><strong>What happens:</strong> a customer reported this and we can repeat it.</p><p><strong>Done when:</strong> it is fixed and covered by a test.</p>',
            'feature' => '<p>Follow the agreed design and make sure it works well on a phone.</p><p><strong>Done when:</strong> a teammate has reviewed it.</p>',
            default => '<p>Share the result with the team when this is finished.</p>',
        };
    }

    /** @return array<int, array{text: string, completed: bool}>|null */
    private function checklist(string $title): ?array
    {
        return match ($title) {
            'Pay an invoice by card' => [
                ['text' => 'Payment form', 'completed' => true],
                ['text' => 'Successful payment', 'completed' => true],
                ['text' => 'Declined card', 'completed' => false],
                ['text' => 'Test on a phone', 'completed' => false],
            ],
            'Launch checklist and go live' => [
                ['text' => 'Check every form', 'completed' => false],
                ['text' => 'Turn on redirects', 'completed' => false],
                ['text' => 'Tell customers', 'completed' => false],
            ],
            default => null,
        };
    }
}
