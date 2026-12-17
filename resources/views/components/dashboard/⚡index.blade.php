<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Computed;
use App\Models\Project;
use App\Models\Task;
use App\Support\CheckIn;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Dashboard · Orbitasks')] class extends Component
{
    #[Computed]
    public function projectCount(): int
    {
        return Project::query()->inCurrentWorkspace(auth()->user())->count();
    }

    #[Computed]
    public function activeProjectCount(): int
    {
        return Project::query()->inCurrentWorkspace(auth()->user())->where('status', 'active')->count();
    }

    #[Computed]
    public function recentProjects()
    {
        return Project::query()->inCurrentWorkspace(auth()->user())->with('team')->latest('updated_at')->limit(3)->get();
    }

    #[Computed]
    public function taskCount(): int
    {
        return Task::query()->whereHas('project', fn ($query) => $query->inCurrentWorkspace(auth()->user()))->count();
    }

    #[Computed]
    public function completedTaskCount(): int
    {
        return Task::query()
            ->whereHas('project', fn ($query) => $query->inCurrentWorkspace(auth()->user()))
            ->whereHas('status', fn ($query) => $query->where('is_complete', true))
            ->count();
    }

    #[Computed]
    public function overdueTaskCount(): int
    {
        return Task::query()
            ->whereHas('project', fn ($query) => $query->inCurrentWorkspace(auth()->user()))
            ->whereDate('due_date', '<', today())
            ->whereHas('status', fn ($query) => $query->where('is_complete', false))
            ->count();
    }

    #[Computed]
    public function upcomingTasks()
    {
        return Task::query()
            ->whereHas('project', fn ($query) => $query->inCurrentWorkspace(auth()->user()))
            ->whereDate('due_date', '>=', today())
            ->whereHas('status', fn ($query) => $query->where('is_complete', false))
            ->with(['project:id,name', 'status:id,name,is_complete', 'assignee:id,name'])
            ->orderBy('due_date')
            ->limit(4)
            ->get();
    }

    /**
     * Today's stand-up for the signed-in person, written from their tasks in this workspace.
     *
     * @return array{done: \Illuminate\Database\Eloquent\Collection<int, Task>, doing: \Illuminate\Database\Eloquent\Collection<int, Task>, blocked: \Illuminate\Database\Eloquent\Collection<int, Task>}
     */
    #[Computed]
    public function checkIn(): array
    {
        $projectIds = Project::query()->inCurrentWorkspace(auth()->user())->pluck('id')->all();

        return CheckIn::for(auth()->user(), $projectIds);
    }
};
?>

<main class="mx-auto w-full max-w-7xl flex-1 px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-indigo-600">Your workspace</p>
                <h1 class="mt-2 break-words text-4xl font-extrabold tracking-tight text-slate-900 sm:text-5xl">
                    Welcome, {{ auth()->user()->name }}
                </h1>
                <p class="mt-3 text-sm text-slate-500">
                    Your account is ready. Here is a snapshot of your work, <span class="font-serif text-lg italic text-indigo-600">all in one orbit.</span>
                </p>
            </div>
        </div>

        <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-soft transition duration-300 ease-spring hover:-translate-y-0.5 hover:shadow-lift">
                <p class="flex items-center gap-2 text-sm font-medium text-slate-500"><span class="h-2 w-2 rounded-full bg-indigo-500" aria-hidden="true"></span>Projects</p>
                <p class="mt-3 font-display text-4xl font-extrabold tracking-tight text-slate-900">{{ $this->projectCount }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $this->activeProjectCount }} active</p>
            </div>

            <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-soft transition duration-300 ease-spring hover:-translate-y-0.5 hover:shadow-lift">
                <p class="flex items-center gap-2 text-sm font-medium text-slate-500"><span class="h-2 w-2 rounded-full bg-amber-400" aria-hidden="true"></span>Tasks</p>
                <p class="mt-3 font-display text-4xl font-extrabold tracking-tight text-slate-900">{{ $this->taskCount }}</p>
                <p class="mt-1 text-xs text-slate-500">Total tasks</p>
            </div>

            <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-soft transition duration-300 ease-spring hover:-translate-y-0.5 hover:shadow-lift">
                <p class="flex items-center gap-2 text-sm font-medium text-slate-500"><span class="h-2 w-2 rounded-full bg-emerald-600" aria-hidden="true"></span>Completed</p>
                <p class="mt-3 font-display text-4xl font-extrabold tracking-tight text-emerald-600">{{ $this->completedTaskCount }}</p>
                <p class="mt-1 text-xs text-slate-500">Tasks finished</p>
            </div>

            <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-soft transition duration-300 ease-spring hover:-translate-y-0.5 hover:shadow-lift">
                <p class="flex items-center gap-2 text-sm font-medium text-slate-500"><span class="h-2 w-2 rounded-full bg-red-600" aria-hidden="true"></span>Overdue</p>
                <p class="mt-3 font-display text-4xl font-extrabold tracking-tight text-amber-600">{{ $this->overdueTaskCount }}</p>
                <p class="mt-1 text-xs text-slate-500">Need attention</p>
            </div>
        </div>

        <div class="mt-8 grid gap-5 lg:grid-cols-2">
            <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="font-display text-lg font-bold text-slate-900">Recent projects</h2>
                        <p class="mt-1 text-sm text-slate-500">Your latest workspaces.</p>
                    </div>
                    @if ($this->projectCount > 0)
                        <a href="{{ route('projects.index') }}" wire:navigate class="rounded-full bg-slate-100 px-3 py-1.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">View all</a>
                    @endif
                </div>

                @if ($this->recentProjects->isNotEmpty())
                    <ul class="mt-5 divide-y divide-slate-100">
                        @foreach ($this->recentProjects as $project)
                            <li wire:key="recent-project-{{ $project->id }}" class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                <div class="min-w-0">
                                    <a href="{{ route('projects.show', $project) }}" wire:navigate class="block truncate text-sm font-medium text-slate-900 hover:text-indigo-600 focus:outline-none focus-visible:underline">{{ $project->name }}</a>
                                    <span class="mt-1 block text-xs text-slate-500">{{ $project->team?->name ?? 'Personal project' }} · Updated {{ $project->updated_at->diffForHumans() }}</span>
                                </div>
                                <span @class([
                                    'shrink-0 rounded-full px-2.5 py-1 text-xs font-medium capitalize',
                                    'bg-emerald-50 text-emerald-700' => $project->status === 'active',
                                    'bg-slate-100 text-slate-600' => $project->status === 'archived',
                                ])>{{ $project->status }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="mt-6 rounded-2xl border border-dashed border-slate-300 px-5 py-8 text-center">
                        <span class="mx-auto flex h-10 w-10 items-center justify-center rounded-full bg-indigo-50 text-indigo-600" aria-hidden="true">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h6l2 2h8.5v9.5a2 2 0 0 1-2 2h-14a2 2 0 0 1-2-2v-9.5a2 2 0 0 1 2-2Z" /></svg>
                        </span>
                        <h3 class="mt-3 text-sm font-semibold text-slate-900">No projects yet</h3>
                        <p class="mt-1 text-sm text-slate-500">Create a project to give your work a home.</p>
                        <a href="{{ route('projects.create') }}" wire:navigate class="mt-3 inline-flex rounded-full bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-soft hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">Create project</a>
                    </div>
                @endif
            </section>

            <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-soft">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="font-display text-lg font-bold text-slate-900">Upcoming tasks</h2>
                        <p class="mt-1 text-sm text-slate-500">A quick look at what needs your attention.</p>
                    </div>
                </div>

                @if ($this->upcomingTasks->isNotEmpty())
                    <ul class="mt-5 divide-y divide-slate-100">
                        @foreach ($this->upcomingTasks as $task)
                            <li wire:key="upcoming-task-{{ $task->id }}" class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                <div class="min-w-0">
                                    <a href="{{ route('projects.board', $task->project) }}" wire:navigate class="block truncate text-sm font-medium text-slate-900 hover:text-indigo-600 focus:outline-none focus-visible:underline">{{ $task->title }}</a>
                                    <span class="mt-1 block truncate text-xs text-slate-500">{{ $task->project->name }} · {{ $task->status->name }} · {{ $task->assignee?->name ?? 'Unassigned' }}</span>
                                </div>
                                <span class="shrink-0 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800">{{ $task->due_date->format('M j') }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <a href="{{ route('tasks.index') }}" wire:navigate class="mt-5 inline-flex rounded-full bg-slate-100 px-3 py-1.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">View all tasks</a>
                @else
                    <div class="mt-6 rounded-2xl border border-dashed border-slate-300 px-5 py-8 text-center">
                        <span class="mx-auto flex h-10 w-10 items-center justify-center rounded-full bg-emerald-50 text-emerald-700" aria-hidden="true">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="5" width="16" height="16" rx="2" /><path stroke-linecap="round" stroke-linejoin="round" d="M8 3v4m8-4v4M4 10h16m-11 5 2 2 4-4" /></svg>
                        </span>
                        <h3 class="mt-3 text-sm font-semibold text-slate-900">Nothing scheduled</h3>
                        <p class="mt-1 text-sm text-slate-500">Tasks with upcoming due dates will appear here.</p>
                        @if ($this->projectCount > 0)
                            <a href="{{ route('projects.board', Project::query()->inCurrentWorkspace(auth()->user())->first()) }}" wire:navigate class="mt-3 inline-flex rounded-full bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-soft hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">Open a project board</a>
                        @endif
                    </div>
                @endif
            </section>
        </div>

        @php
            $checkIn = $this->checkIn;
            $checkInSections = ['done' => 'Done since yesterday', 'doing' => 'Working on', 'blocked' => 'Blocked'];
        @endphp
        <section class="mt-8 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft" aria-labelledby="check-in-heading" x-data="{ copied: false }">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="check-in-heading" class="font-display text-lg font-bold text-slate-900">Your check-in</h2>
                    <p class="mt-1 text-sm text-slate-500">Written from your tasks, so you can skip the stand-up typing. Post it to your team on Team pulse.</p>
                </div>
                <button type="button" x-on:click="navigator.clipboard.writeText($refs.checkInText.value).then(() => { copied = true; setTimeout(() => copied = false, 2000) })" class="rounded-full bg-slate-100 px-3 py-1.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">
                    <span x-show="! copied">Copy as text</span>
                    <span x-show="copied" x-cloak>Copied</span>
                </button>
                <textarea x-ref="checkInText" class="hidden" aria-hidden="true" tabindex="-1">{{ CheckIn::asText($checkIn) }}</textarea>
            </div>
            <div class="mt-5 grid gap-5 md:grid-cols-3">
                @foreach ($checkInSections as $key => $heading)
                    <div>
                        <h3 @class([
                            'text-xs font-semibold uppercase tracking-[0.14em]',
                            'text-emerald-700' => $key === 'done',
                            'text-indigo-600' => $key === 'doing',
                            'text-red-600' => $key === 'blocked',
                        ])>{{ $heading }}</h3>
                        <ul class="mt-2 space-y-1.5">
                            @forelse ($checkIn[$key] as $task)
                                <li wire:key="check-in-{{ $key }}-{{ $task->id }}" class="flex min-w-0 gap-2 text-sm">
                                    <span class="shrink-0 font-mono text-[11px] leading-5 text-slate-500">{{ $task->issueKey($task->project) }}</span>
                                    <a href="{{ route('projects.tasks.edit', ['project' => $task->project_id, 'task' => $task->id]) }}" wire:navigate class="truncate text-slate-800 hover:text-indigo-700 focus:outline-none focus-visible:underline">{{ $task->title }}</a>
                                </li>
                            @empty
                                <li class="text-sm text-slate-400">Nothing</li>
                            @endforelse
                        </ul>
                    </div>
                @endforeach
            </div>
        </section>
    </main>
