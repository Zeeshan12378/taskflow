@extends('layouts.marketing')

@section('title', 'Orbitasks · Every task, in its orbit')

@section('content')
    @php
        $columns = [
            ['name' => 'To do', 'count' => 4, 'bar' => 'border-t-slate-300', 'tasks' => ['Pricing page copy', 'Set up analytics']],
            ['name' => 'In progress', 'count' => 3, 'bar' => 'border-t-amber-400', 'tasks' => ['Hero illustration', 'Onboarding emails']],
            ['name' => 'In review', 'count' => 2, 'bar' => 'border-t-blue-500', 'tasks' => ['Signup flow QA']],
            ['name' => 'Done', 'count' => 9, 'bar' => 'border-t-emerald-600', 'tasks' => ['Domain & SSL']],
        ];

        $features = [
            ['title' => 'Boards that flow', 'body' => 'Drag tasks across your own statuses. Task keys like WEB-142 make every item easy to find.', 'tint' => 'bg-indigo-100 text-indigo-700', 'icon' => 'M3 4h5v16H3zM10 4h5v10h-5zM17 4h4v13h-4z'],
            ['title' => 'Sprints in cycles', 'body' => 'Plan, start and close cycles. Unfinished work rolls forward on its own.', 'tint' => 'bg-amber-100 text-amber-800', 'icon' => 'M21 12a9 9 0 1 1-3-6.7M21 4v5h-5'],
            ['title' => 'Workspaces & roles', 'body' => 'Invite by email as Owner, Admin, Member or Viewer. Viewers can still comment.', 'tint' => 'bg-emerald-100 text-emerald-800', 'icon' => 'M9 11.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM2.5 20c.8-3.5 3.4-5.5 6.5-5.5s5.7 2 6.5 5.5M17 14.5c2.3.2 4 1.8 4.5 4.5'],
            ['title' => 'Reports that matter', 'body' => 'Burndown, workload and overdue work at a glance, per project.', 'tint' => 'bg-blue-100 text-blue-800', 'icon' => 'M4 19V9M10 19V5M16 19v-7M22 19H2'],
        ];

        $memberFeatures = [
            ['title' => 'Focus mode', 'body' => 'Pings wait while you focus. Teammates see when you’re back, so nobody has to chase you.', 'tint' => 'bg-indigo-100 text-indigo-800'],
            ['title' => 'Capacity check', 'body' => 'Assigning to someone who is already full shows a warning and suggests a teammate with room.', 'tint' => 'bg-amber-100 text-amber-800'],
            ['title' => 'Waiting clocks', 'body' => 'Link what a task is blocked by. A clock shows how long it has waited, and the assignee hears the moment it is free.', 'tint' => 'bg-red-100 text-red-800'],
            ['title' => 'Auto check-in', 'body' => 'No stand-up meeting. Your daily update is drafted from what you moved yesterday.', 'tint' => 'bg-emerald-100 text-emerald-800'],
            ['title' => 'Handoff mode', 'body' => 'Going on leave? Pick a teammate to cover and your open work moves to them, so nothing gets lost.', 'tint' => 'bg-blue-100 text-blue-800'],
            ['title' => 'Quiet credit', 'body' => 'Reviews, unblocks and helpful comments on others’ work count in the team’s weekly credit.', 'tint' => 'bg-slate-200 text-slate-800'],
        ];

        $faqs = [
            ['q' => 'Is Orbitasks free?', 'a' => 'Yes. Every feature is free for small teams while Orbitasks is in early access.'],
            ['q' => 'Does it work on my phone?', 'a' => 'Every screen works in the mobile browser, and you can add Orbitasks to your home screen.'],
            ['q' => 'Who can see my workspace?', 'a' => 'Only people you invite. Viewers can read and comment but cannot change tasks.'],
            ['q' => 'Can I break big tasks down?', 'a' => 'Yes. Tasks hold subtasks, and subtasks can hold smaller steps of their own.'],
            ['q' => 'Is there AI in Orbitasks?', 'a' => 'It is in development. Writing tasks from notes, breaking work down, thread summaries and sprint planning are coming soon, powered by Claude.'],
            ['q' => 'Can I add screenshots to a task?', 'a' => 'Yes. Drag, paste or pick up to 20 images per task. They are stored privately and only your team can open them.'],
        ];
    @endphp

    <section class="mx-auto flex max-w-6xl flex-col items-center px-5 pb-12 pt-16 text-center sm:px-8 sm:pt-20">
        <span class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-600 shadow-soft">
            <span class="h-2 w-2 rounded-full bg-emerald-600"></span>
            Free for teams while in early access
        </span>
        <h1 class="mt-6 max-w-4xl text-5xl font-extrabold leading-[0.98] tracking-tight text-slate-900 sm:text-7xl lg:text-[5.5rem]">
            Every task, <span class="font-serif font-normal italic tracking-normal text-indigo-500">in its orbit.</span>
        </h1>
        <p class="mt-6 max-w-2xl text-lg leading-8 text-slate-600 sm:text-xl">
            Orbitasks keeps projects, sprints and people circling the same goal. Plan on boards, ship in cycles, and see what needs you today.
        </p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="{{ route('register') }}" class="rounded-full bg-indigo-600 px-7 py-3.5 text-base font-semibold text-white shadow-[0_12px_28px_-10px_rgb(228_87_46/0.7)] transition hover:-translate-y-0.5 hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2 motion-reduce:hover:translate-y-0">Create your workspace</a>
            <a href="{{ route('features') }}" class="rounded-full border border-slate-200 bg-white px-7 py-3.5 text-base font-semibold text-slate-900 transition hover:border-slate-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2">See all features</a>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-5 pb-24 sm:px-8" aria-label="Board preview">
        <div class="rounded-[2rem] bg-slate-100 p-3 shadow-lift sm:p-5">
            <div class="rounded-3xl bg-white p-5 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Website launch · Sprint 14</p>
                        <p class="font-display text-2xl font-bold">Board</p>
                    </div>
                    <div class="flex gap-1.5 text-sm font-semibold">
                        <span class="rounded-full bg-slate-900 px-3.5 py-1.5 text-white">Board</span>
                        <span class="rounded-full bg-slate-100 px-3.5 py-1.5">List</span>
                        <span class="rounded-full bg-slate-100 px-3.5 py-1.5">Calendar</span>
                    </div>
                </div>
                <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($columns as $column)
                        <div class="flex flex-col gap-2.5 rounded-2xl bg-slate-50 p-3.5">
                            <p class="text-sm font-bold">{{ $column['name'] }} · {{ $column['count'] }}</p>
                            @foreach ($column['tasks'] as $task)
                                <div class="rounded-xl border border-t-4 border-slate-200 bg-white px-3 py-3 text-sm font-semibold {{ $column['bar'] }}">{{ $task }}</div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section id="features" class="mx-auto max-w-6xl px-5 pb-24 sm:px-8">
        <h2 class="max-w-3xl text-4xl font-extrabold leading-tight text-slate-900 sm:text-5xl">
            Everything your team needs, <span class="font-serif font-normal italic tracking-normal text-indigo-500">nothing it doesn’t.</span>
        </h2>
        <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($features as $feature)
                <div class="rounded-3xl border border-slate-200 bg-white p-7 transition hover:-translate-y-1 hover:shadow-soft motion-reduce:hover:translate-y-0">
                    <span class="flex h-12 w-12 items-center justify-center rounded-2xl {{ $feature['tint'] }}">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $feature['icon'] }}" /></svg>
                    </span>
                    <h3 class="mt-4 font-display text-xl font-bold">{{ $feature['title'] }}</h3>
                    <p class="mt-2 leading-7 text-slate-600">{{ $feature['body'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <section class="mx-auto grid max-w-6xl items-center gap-12 px-5 pb-24 sm:px-8 lg:grid-cols-2">
        <div>
            <h2 class="text-4xl font-extrabold leading-tight text-slate-900 sm:text-5xl">
                Tickets that hold <span class="font-serif font-normal italic tracking-normal text-indigo-500">the whole story.</span>
            </h2>
            <p class="mt-5 text-lg leading-8 text-slate-600">Break work into subtasks, and subtasks into smaller steps. Keep the discussion, the people and the dates right beside the work.</p>
            <ul class="mt-6 space-y-3 font-semibold">
                @foreach (['Nested subtasks, three levels deep', 'Image attachments: drop, paste or pick', 'Blocked-by links between tasks', 'Comments and activity on every task', 'Quick add with ⌘K, in plain words', 'Board, list and calendar views'] as $point)
                    <li class="flex items-center gap-3">
                        <span class="flex h-6 w-6 items-center justify-center rounded-lg bg-emerald-600 text-white">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" aria-hidden="true"><path d="m5 12 5 5 9-10" /></svg>
                        </span>
                        {{ $point }}
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-lift">
            <div class="flex items-center gap-2">
                <span class="rounded-full bg-indigo-100 px-2.5 py-1 text-xs font-bold text-indigo-700">WEB-142</span>
                <span class="font-semibold">Write onboarding email sequence</span>
            </div>
            <div class="mt-4 space-y-1.5 text-sm">
                <div class="flex justify-between rounded-xl bg-slate-50 px-3 py-2.5"><span>Write the emails</span><span class="font-semibold text-amber-800">3 of 5</span></div>
                <div class="ml-4 flex justify-between border-l-2 border-slate-200 px-3 py-2.5"><span>“Plan your first sprint” email</span><span class="font-semibold text-blue-700">In review</span></div>
                <div class="ml-10 flex justify-between border-l-2 border-slate-200 px-3 py-2.5"><span>Check copy on mobile</span><span class="font-semibold text-slate-600">To do</span></div>
                <div class="flex justify-between rounded-xl bg-slate-50 px-3 py-2.5"><span>Design the template</span><span class="font-semibold text-emerald-700">Done</span></div>
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-5 pb-24 sm:px-8" aria-labelledby="ai-coming-soon">
        <div class="overflow-hidden rounded-[2rem] border border-amber-200 bg-gradient-to-br from-amber-50 via-white to-indigo-50 p-8 sm:p-12">
            <div class="grid items-center gap-10 lg:grid-cols-[1.1fr_1fr]">
                <div>
                    <span class="inline-flex items-center gap-2 rounded-full bg-amber-100 px-3 py-1 text-xs font-bold uppercase tracking-[0.14em] text-amber-900"><span class="h-2 w-2 animate-pulse rounded-full bg-amber-500 motion-reduce:animate-none" aria-hidden="true"></span>Coming soon · In development</span>
                    <h2 id="ai-coming-soon" class="mt-4 text-4xl font-extrabold leading-tight text-slate-900 sm:text-5xl">
                        AI that does <span class="font-serif font-normal italic tracking-normal text-indigo-500">the busywork.</span>
                    </h2>
                    <p class="mt-4 max-w-xl text-lg leading-8 text-slate-600">We are building AI into Orbitasks, powered by Claude. Turn rough notes into tasks, break big work into steps, catch up on long threads and plan sprints that fit your team.</p>
                    <a href="{{ route('ai') }}" class="mt-7 inline-flex rounded-full bg-indigo-600 px-6 py-3 text-base font-semibold text-white shadow-soft transition hover:bg-indigo-700">See what’s coming</a>
                </div>
                <ul class="grid gap-3 sm:grid-cols-2">
                    @foreach (['Write it for me' => 'A full task from one line', 'Break it down' => 'Subtasks in the right order', 'Catch me up' => 'Long threads in a few lines', 'Sprint planner' => 'Plans that fit real capacity'] as $aiTitle => $aiBody)
                        <li class="rounded-2xl border border-white bg-white/80 p-4 shadow-soft">
                            <p class="font-display font-bold text-slate-900">{{ $aiTitle }}</p>
                            <p class="mt-1 text-sm text-slate-600">{{ $aiBody }}</p>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-5 pb-24 sm:px-8">
        <p class="text-xs font-bold uppercase tracking-[0.14em] text-indigo-600">New in Orbitasks</p>
        <h2 class="mt-3 max-w-3xl text-4xl font-extrabold leading-tight text-slate-900 sm:text-5xl">
            Built for the people <span class="font-serif font-normal italic tracking-normal text-indigo-500">doing the work.</span>
        </h2>
        <p class="mt-4 max-w-2xl text-lg leading-8 text-slate-600">Most task tools are made for managers watching progress. These are for the members making it.</p>
        <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($memberFeatures as $feature)
                <div class="rounded-3xl border border-slate-200 bg-white p-6">
                    <span class="inline-flex rounded-full px-3 py-1 text-xs font-bold {{ $feature['tint'] }}">{{ $feature['title'] }}</span>
                    <p class="mt-3 leading-7 text-slate-600">{{ $feature['body'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <section class="bg-slate-100 py-24">
        <div class="mx-auto max-w-6xl px-5 sm:px-8">
            <h2 class="text-4xl font-extrabold text-slate-900 sm:text-5xl">Three steps to <span class="font-serif font-normal italic tracking-normal text-indigo-500">calm.</span></h2>
            <div class="mt-10 grid gap-5 md:grid-cols-3">
                @foreach ([['01', 'Create a workspace', 'Name it, pick a project key, invite your team.', 'text-indigo-500'], ['02', 'Plan a cycle', 'Pull tasks from the backlog into a two-week sprint.', 'text-amber-700'], ['03', 'Ship and repeat', 'Move cards, get notified, close the cycle with a summary.', 'text-emerald-600']] as [$number, $title, $body, $color])
                    <div class="rounded-3xl border border-slate-200 bg-white p-7">
                        <span class="font-display text-5xl font-extrabold {{ $color }}">{{ $number }}</span>
                        <h3 class="mt-3 font-display text-xl font-bold">{{ $title }}</h3>
                        <p class="mt-2 leading-7 text-slate-600">{{ $body }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-3xl px-5 py-24 sm:px-8">
        <h2 class="text-center text-3xl font-extrabold text-slate-900 sm:text-4xl">Questions, answered</h2>
        <div class="mt-8 space-y-3">
            @foreach ($faqs as $faq)
                <details class="group rounded-2xl border border-slate-200 bg-white px-6 py-5">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-lg font-semibold">
                        {{ $faq['q'] }}
                        <span class="text-2xl leading-none text-indigo-500 transition group-open:rotate-45" aria-hidden="true">+</span>
                    </summary>
                    <p class="mt-3 leading-7 text-slate-600">{{ $faq['a'] }}</p>
                </details>
            @endforeach
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-5 pb-24 sm:px-8">
        <div class="flex flex-col items-center gap-5 rounded-[2rem] bg-indigo-100 px-6 py-16 text-center">
            <h2 class="text-4xl font-extrabold text-slate-900 sm:text-5xl">Free while we grow.</h2>
            <p class="max-w-xl text-lg text-slate-700">Unlimited projects and tasks for small teams during early access.</p>
            <a href="{{ route('register') }}" class="rounded-full bg-indigo-600 px-7 py-3.5 font-semibold text-white transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2">Get started free</a>
        </div>
    </section>
@endsection
