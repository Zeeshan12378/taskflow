@extends('layouts.marketing')

@section('title', 'AI features (coming soon) · Orbitasks')

@section('content')
    @php
        $aiFeatures = [
            [
                'title' => 'Write it for me',
                'tag' => 'Tasks',
                'body' => 'Type a rough note like “fix checkout bug on mobile, Sara, by Friday”. Orbitasks turns it into a full task with a clear title, a description, a checklist and a suggested estimate.',
                'tint' => 'bg-indigo-100 text-indigo-800',
            ],
            [
                'title' => 'Break it down',
                'tag' => 'Subtasks',
                'body' => 'One click splits a big task into subtasks and smaller steps, in the right order. You review the list and keep only what you want.',
                'tint' => 'bg-amber-100 text-amber-800',
            ],
            [
                'title' => 'Catch me up',
                'tag' => 'Comments',
                'body' => 'Long comment thread? Get a short summary of what was decided, what is still open and who is waiting on whom, plus what changed while you were away.',
                'tint' => 'bg-emerald-100 text-emerald-800',
            ],
            [
                'title' => 'Smart triage',
                'tag' => 'Board',
                'body' => 'New tasks get a suggested priority, type and labels, and a teammate with room to take it, using the same capacity data as Team pulse.',
                'tint' => 'bg-blue-100 text-blue-800',
            ],
            [
                'title' => 'Sprint planner',
                'tag' => 'Cycles',
                'body' => 'Ask for next sprint and get a plan that fits the team’s real capacity, with the tasks that are blocked or likely to slip flagged before you start.',
                'tint' => 'bg-red-100 text-red-800',
            ],
            [
                'title' => 'Ask your workspace',
                'tag' => 'Search',
                'body' => 'Ask in plain words: “What is blocking the launch?” or “What did Omar finish this week?” and get an answer with links to the tasks behind it.',
                'tint' => 'bg-slate-200 text-slate-800',
            ],
        ];

        $steps = [
            ['label' => 'Designing', 'body' => 'Deciding where each AI action lives on the board, task and Team pulse screens.', 'state' => 'done'],
            ['label' => 'Building', 'body' => 'Wiring the first actions, “Write it for me” and “Break it down”, to Claude.', 'state' => 'now'],
            ['label' => 'Early access', 'body' => 'Opening the first AI actions to a small group of workspaces for feedback.', 'state' => 'next'],
            ['label' => 'For everyone', 'body' => 'Rolling out to every workspace, with the rest of the list above.', 'state' => 'next'],
        ];

        $promises = [
            ['title' => 'Only when you ask', 'body' => 'AI never runs on its own. Nothing is sent until you click an AI action.'],
            ['title' => 'You stay in control', 'body' => 'Every suggestion is a draft. Nothing changes on your board until you accept it.'],
            ['title' => 'Owners can turn it off', 'body' => 'Workspace owners will be able to switch AI off for the whole workspace.'],
        ];
    @endphp

    <section class="relative isolate overflow-hidden border-b border-slate-200">
        <div class="mx-auto max-w-6xl px-5 py-16 sm:px-8 sm:py-24">
            <span class="inline-flex items-center gap-2 rounded-full bg-amber-100 px-3.5 py-1.5 text-xs font-bold uppercase tracking-[0.14em] text-amber-900">
                <span class="h-2 w-2 animate-pulse rounded-full bg-amber-500 motion-reduce:animate-none" aria-hidden="true"></span>
                In development · Coming soon
            </span>
            <h1 class="mt-6 max-w-4xl font-display text-5xl font-extrabold leading-[1.05] tracking-tight text-slate-950 sm:text-6xl">
                AI that does the busywork, <span class="font-serif font-normal italic tracking-normal text-indigo-500">so your team doesn’t have to.</span>
            </h1>
            <p class="mt-6 max-w-2xl text-lg leading-8 text-slate-600">
                We are building AI into Orbitasks, powered by Claude. It writes tasks from rough notes, breaks big work into steps, sums up long threads and plans sprints that fit your team. It isn’t live yet. Here is what is coming.
            </p>
            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                <a href="{{ route('register') }}" class="rounded-full bg-indigo-600 px-7 py-3.5 text-center text-base font-semibold text-white shadow-soft transition hover:bg-indigo-700">Create a free workspace</a>
                <a href="#ai-features" class="rounded-full border border-slate-200 bg-white px-7 py-3.5 text-center text-base font-semibold text-slate-900 transition hover:border-slate-300">See what’s coming</a>
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-5 py-20 sm:px-8" aria-label="Preview">
        <div class="grid items-center gap-10 lg:grid-cols-2">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.14em] text-indigo-600">A sneak peek</p>
                <h2 class="mt-3 text-4xl font-extrabold leading-tight text-slate-900">From one line <span class="font-serif font-normal italic tracking-normal text-indigo-500">to a plan.</span></h2>
                <p class="mt-4 text-lg leading-8 text-slate-600">Write what you need the way you would say it. Orbitasks drafts the task and its steps, and you decide what to keep.</p>
                <p class="mt-4 text-sm text-slate-500">This is a design preview. The real screens may change while we build them.</p>
            </div>
            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-lift">
                <div class="rounded-2xl bg-slate-50 px-4 py-3 text-sm text-slate-700">
                    <span class="font-semibold text-slate-900">You:</span> launch the new pricing page next week, Sara does design
                </div>
                <div class="mt-4 flex items-center gap-2 text-xs font-semibold text-indigo-700">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v3m0 12v3m9-9h-3M6 12H3m14.5-6.5-2 2m-7 7-2 2m11 0-2-2m-7-7-2-2" /></svg>
                    Drafted by AI · review before saving
                </div>
                <div class="mt-3 rounded-2xl border border-slate-200 p-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full bg-indigo-100 px-2.5 py-1 text-xs font-bold text-indigo-700">WEB-161</span>
                        <span class="font-semibold text-slate-900">Launch the new pricing page</span>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2 text-xs font-semibold">
                        <span class="rounded-full bg-amber-100 px-2.5 py-1 text-amber-900">High priority</span>
                        <span class="rounded-full border border-slate-200 px-2.5 py-1 text-slate-600">Due next Friday</span>
                        <span class="rounded-full border border-slate-200 px-2.5 py-1 text-slate-600">8 points</span>
                    </div>
                    <ul class="mt-4 space-y-1.5 text-sm">
                        @foreach (['Design the pricing table · Sara', 'Write plan descriptions and FAQ', 'Build the page and checkout links', 'Check it on mobile', 'Publish and announce'] as $step)
                            <li class="flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2"><span class="h-4 w-4 shrink-0 rounded-md border border-slate-300" aria-hidden="true"></span>{{ $step }}</li>
                        @endforeach
                    </ul>
                    <div class="mt-4 flex justify-end gap-2">
                        <span class="rounded-full border border-slate-200 px-3.5 py-1.5 text-sm font-semibold text-slate-600">Edit</span>
                        <span class="rounded-full bg-indigo-600 px-3.5 py-1.5 text-sm font-semibold text-white">Create task</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="ai-features" class="mx-auto max-w-6xl scroll-mt-24 px-5 pb-20 sm:px-8">
        <h2 class="max-w-3xl text-4xl font-extrabold leading-tight text-slate-900 sm:text-5xl">
            What’s coming <span class="font-serif font-normal italic tracking-normal text-indigo-500">to Orbitasks AI.</span>
        </h2>
        <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($aiFeatures as $feature)
                <article class="flex flex-col rounded-3xl border border-slate-200 bg-white p-7 transition hover:-translate-y-1 hover:shadow-soft motion-reduce:hover:translate-y-0">
                    <div class="flex items-center justify-between gap-3">
                        <span class="inline-flex rounded-full px-3 py-1 text-xs font-bold {{ $feature['tint'] }}">{{ $feature['tag'] }}</span>
                        <span class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-400">Soon</span>
                    </div>
                    <h3 class="mt-4 font-display text-xl font-bold text-slate-900">{{ $feature['title'] }}</h3>
                    <p class="mt-2 leading-7 text-slate-600">{{ $feature['body'] }}</p>
                </article>
            @endforeach
        </div>
    </section>

    <section class="bg-slate-100 py-20">
        <div class="mx-auto max-w-6xl px-5 sm:px-8">
            <h2 class="text-4xl font-extrabold leading-tight text-slate-900">Where we are <span class="font-serif font-normal italic tracking-normal text-indigo-500">right now.</span></h2>
            <ol class="mt-10 grid gap-4 md:grid-cols-4">
                @foreach ($steps as $step)
                    <li @class(['rounded-3xl p-6', 'bg-white shadow-soft ring-2 ring-indigo-500' => $step['state'] === 'now', 'bg-white/70' => $step['state'] !== 'now'])>
                        <span @class([
                            'inline-flex rounded-full px-2.5 py-1 text-xs font-bold',
                            'bg-emerald-100 text-emerald-800' => $step['state'] === 'done',
                            'bg-indigo-100 text-indigo-800' => $step['state'] === 'now',
                            'bg-slate-200 text-slate-600' => $step['state'] === 'next',
                        ])>{{ ['done' => 'Done', 'now' => 'In progress', 'next' => 'Up next'][$step['state']] }}</span>
                        <h3 class="mt-3 font-display text-lg font-bold text-slate-900">{{ $step['label'] }}</h3>
                        <p class="mt-1 text-sm leading-6 text-slate-600">{{ $step['body'] }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-5 py-20 sm:px-8">
        <h2 class="text-4xl font-extrabold leading-tight text-slate-900">Built to be <span class="font-serif font-normal italic tracking-normal text-indigo-500">trusted.</span></h2>
        <div class="mt-10 grid gap-5 md:grid-cols-3">
            @foreach ($promises as $promise)
                <div class="rounded-3xl border border-slate-200 bg-white p-7">
                    <h3 class="font-display text-lg font-bold text-slate-900">{{ $promise['title'] }}</h3>
                    <p class="mt-2 leading-7 text-slate-600">{{ $promise['body'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-5 pb-20 sm:px-8">
        <div class="rounded-3xl bg-slate-900 px-6 py-10 text-white sm:px-10">
            <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="font-display text-2xl font-bold">Start now, get AI the day it lands.</h2>
                    <p class="mt-2 text-sm text-slate-300">Every workspace gets the AI features when they are ready.</p>
                </div>
                <a href="{{ route('register') }}" class="rounded-full bg-indigo-500 px-6 py-3 text-center text-sm font-semibold text-white hover:bg-indigo-400">Create a free workspace</a>
            </div>
        </div>
    </section>
@endsection
