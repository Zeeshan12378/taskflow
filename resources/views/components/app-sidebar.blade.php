<div>
    <div
        x-cloak
        x-show="sidebarOpen"
        x-transition.opacity
        x-on:click="sidebarOpen = false"
        class="fixed inset-0 z-40 bg-slate-900/30 backdrop-blur-sm md:hidden"
        aria-hidden="true"
    ></div>

    <aside
        id="app-sidebar"
        aria-label="Main sidebar"
        :class="{
            'md:w-20': sidebarCollapsed,
            'md:w-64': ! sidebarCollapsed,
            'translate-x-0': sidebarOpen,
            '-translate-x-full': ! sidebarOpen,
        }"
        class="fixed inset-y-0 left-0 z-50 flex w-64 -translate-x-full flex-col border-slate-200 bg-slate-100 text-slate-700 transition-all duration-200 ease-in-out md:sticky md:top-0 md:z-20 md:h-screen md:translate-x-0 md:border-r"
    >
        <div class="flex h-20 shrink-0 items-center overflow-hidden px-5" :class="sidebarCollapsed ? 'justify-center !px-2' : ''">
            <a
                href="{{ route('dashboard') }}"
                wire:navigate
                x-on:click="sidebarOpen = false"
                class="flex min-w-0 flex-1 items-center gap-3 overflow-hidden rounded-lg px-2 py-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-indigo-400"
                :class="sidebarCollapsed ? 'flex-none !px-0' : ''"
                aria-label="Orbitasks dashboard"
                title="Orbitasks"
            >
                <span x-show="! sidebarCollapsed" x-transition.opacity class="block min-w-0 flex-1">
                    <x-brand-logo variant="full" class="h-auto w-full max-w-[216px]" />
                </span>
                <span x-show="sidebarCollapsed" x-transition.opacity class="block h-10 w-10 shrink-0">
                    <x-brand-logo variant="icon" class="h-10 w-10" />
                </span>
            </a>
        </div>

        <button
            type="button"
            x-on:click="sidebarOpen = false"
            aria-label="Close navigation menu"
            class="absolute right-3 top-5 inline-flex h-10 w-10 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-200/70 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 md:hidden"
        >
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="m6 6 12 12M18 6 6 18" /></svg>
        </button>

        @php
            $sidebarProjects = \App\Models\Project::query()->inCurrentWorkspace(auth()->user())->orderBy('name')->get(['id', 'name']);
            $routeProject = request()->route('project');
            $currentProjectId = $routeProject instanceof \App\Models\Project ? $routeProject->id : (is_numeric($routeProject) ? (int) $routeProject : null);
            $projectsExpanded = request()->routeIs('projects.*') || $sidebarProjects->count() <= 6;
            $projectDotColors = ['bg-indigo-500', 'bg-emerald-600', 'bg-amber-400', 'bg-blue-500', 'bg-red-600'];
        @endphp

        <div class="px-3 pt-4">
            <livewire:workspace-switcher />
        </div>

        <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-6" aria-label="Main navigation">
            <a
                href="{{ route('dashboard') }}"
                wire:navigate
                x-on:click="sidebarOpen = false"
                @if (request()->routeIs('dashboard')) aria-current="page" @endif
                @class([
                    'flex items-center gap-3 overflow-hidden rounded-xl px-3 py-2.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600',
                    'bg-white font-semibold text-slate-900 shadow-soft [&>svg]:text-indigo-500' => request()->routeIs('dashboard'),
                    'text-slate-600 hover:bg-slate-200/70 hover:text-slate-900' => ! request()->routeIs('dashboard'),
                ])
                :class="sidebarCollapsed ? 'justify-center !px-0' : ''"
                title="Dashboard"
            >
                <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m3 10 9-7 9 7M5 9v12h14V9M9 21v-7h6v7" /></svg>
                <span x-show="! sidebarCollapsed" x-transition.opacity class="whitespace-nowrap">Dashboard</span>
            </a>

            <div x-data="{ open: {{ $projectsExpanded ? 'true' : 'false' }} }">
                <div class="flex items-center gap-1">
                    <a href="{{ route('projects.index') }}" wire:navigate x-on:click="sidebarOpen = false" @if (request()->routeIs('projects.index')) aria-current="page" @endif @class([
                        'flex min-w-0 flex-1 items-center gap-3 overflow-hidden rounded-xl px-3 py-2.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600',
                        'bg-white font-semibold text-slate-900 shadow-soft [&>svg]:text-indigo-500' => request()->routeIs('projects.index'),
                        'text-slate-600 hover:bg-slate-200/70 hover:text-slate-900' => ! request()->routeIs('projects.index'),
                    ]) :class="sidebarCollapsed ? 'justify-center !px-0' : ''" title="Projects">
                        <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h6l2 2h8.5v9.5a2 2 0 0 1-2 2h-14a2 2 0 0 1-2-2v-9.5a2 2 0 0 1 2-2Z" /></svg>
                        <span x-show="! sidebarCollapsed" x-transition.opacity class="whitespace-nowrap">Projects</span>
                    </a>
                    <button type="button" x-show="! sidebarCollapsed" x-on:click="open = ! open" :aria-expanded="open" aria-label="Toggle project list" class="inline-flex h-9 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-200/70">
                        <svg class="h-4 w-4 transition-transform" :class="open ? 'rotate-90' : ''" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.25 4.5a.75.75 0 0 1 1.06 0l5 5a.75.75 0 0 1 0 1.06l-5 5a.75.75 0 1 1-1.06-1.06L11.72 10 7.25 5.56a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" /></svg>
                    </button>
                </div>
                <div x-show="open && ! sidebarCollapsed" x-transition.opacity class="ml-3 mt-1 space-y-0.5 pl-2">
                    @forelse ($sidebarProjects as $sidebarProject)
                        <a href="{{ route('projects.board', $sidebarProject) }}" wire:navigate x-on:click="sidebarOpen = false" @if ($currentProjectId === $sidebarProject->id) aria-current="page" @endif @class([
                            'flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600',
                            'bg-white font-semibold text-slate-900 shadow-soft' => $currentProjectId === $sidebarProject->id,
                            'text-slate-600 hover:bg-slate-200/70 hover:text-slate-900' => $currentProjectId !== $sidebarProject->id,
                        ]) title="{{ $sidebarProject->name }}"><span @class(['h-2.5 w-2.5 shrink-0 rounded-[3px]', $projectDotColors[$sidebarProject->id % count($projectDotColors)]]) aria-hidden="true"></span><span class="truncate">{{ $sidebarProject->name }}</span></a>
                    @empty
                        <p class="px-3 py-2 text-xs text-slate-500">No projects yet</p>
                    @endforelse
                </div>
            </div>

            <a
                href="{{ route('teams.index') }}"
                wire:navigate
                x-on:click="sidebarOpen = false"
                @if ((request()->routeIs('teams.*') && ! request()->routeIs('teams.pulse'))) aria-current="page" @endif
                @class([
                    'flex items-center gap-3 overflow-hidden rounded-xl px-3 py-2.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600',
                    'bg-white font-semibold text-slate-900 shadow-soft [&>svg]:text-indigo-500' => (request()->routeIs('teams.*') && ! request()->routeIs('teams.pulse')),
                    'text-slate-600 hover:bg-slate-200/70 hover:text-slate-900' => ! (request()->routeIs('teams.*') && ! request()->routeIs('teams.pulse')),
                ])
                :class="sidebarCollapsed ? 'justify-center !px-0' : ''"
                title="Teams"
            >
                <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m16 0v-2a4 4 0 0 0-3-3.87M14 3.13a4 4 0 0 1 0 7.75M14 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" /></svg>
                <span x-show="! sidebarCollapsed" x-transition.opacity class="whitespace-nowrap">Teams</span>
            </a>

            <a
                href="{{ route('pulse') }}"
                wire:navigate
                x-on:click="sidebarOpen = false"
                @if (request()->routeIs('teams.pulse')) aria-current="page" @endif
                @class([
                    'flex items-center gap-3 overflow-hidden rounded-xl px-3 py-2.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600',
                    'bg-white font-semibold text-slate-900 shadow-soft [&>svg]:text-indigo-500' => request()->routeIs('teams.pulse'),
                    'text-slate-600 hover:bg-slate-200/70 hover:text-slate-900' => ! request()->routeIs('teams.pulse'),
                ])
                :class="sidebarCollapsed ? 'justify-center !px-0' : ''"
                title="Team pulse"
            >
                <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12h4l2.5-6 5 12 2.5-6h4" /></svg>
                <span x-show="! sidebarCollapsed" x-transition.opacity class="whitespace-nowrap">Team pulse</span>
            </a>

            <a href="{{ route('ai') }}" x-on:click="sidebarOpen = false" class="flex items-center gap-3 overflow-hidden rounded-xl px-3 py-2.5 text-sm font-medium text-slate-600 transition hover:bg-slate-200/70 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600" :class="sidebarCollapsed ? 'justify-center !px-0' : ''" title="AI features (coming soon)">
                <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3l1.8 4.6L18.5 9l-4.7 1.4L12 15l-1.8-4.6L5.5 9l4.7-1.4L12 3Zm6 11 .9 2.1L21 17l-2.1.9L18 20l-.9-2.1L15 17l2.1-.9L18 14Z" /></svg>
                <span x-show="! sidebarCollapsed" x-transition.opacity class="flex items-center gap-2 whitespace-nowrap">AI features <span class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-amber-900">Soon</span></span>
            </a>

            <a href="{{ route('tasks.mine') }}" wire:navigate x-on:click="sidebarOpen = false" @if (request()->routeIs('tasks.mine')) aria-current="page" @endif @class(['flex items-center gap-3 overflow-hidden rounded-xl px-3 py-2.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600', 'bg-white font-semibold text-slate-900 shadow-soft [&>svg]:text-indigo-500' => request()->routeIs('tasks.mine'), 'text-slate-600 hover:bg-slate-200/70 hover:text-slate-900' => ! request()->routeIs('tasks.mine')]) :class="sidebarCollapsed ? 'justify-center !px-0' : ''" title="My Tasks">
                <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6M4 4h16v16H4z" /></svg>
                <span x-show="! sidebarCollapsed" x-transition.opacity class="whitespace-nowrap">My Tasks</span>
            </a>

            <a
                href="{{ route('profile') }}"
                wire:navigate
                x-on:click="sidebarOpen = false"
                @if (request()->routeIs('profile')) aria-current="page" @endif
                @class([
                    'flex items-center gap-3 overflow-hidden rounded-xl px-3 py-2.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600',
                    'bg-white font-semibold text-slate-900 shadow-soft [&>svg]:text-indigo-500' => request()->routeIs('profile'),
                    'text-slate-600 hover:bg-slate-200/70 hover:text-slate-900' => ! request()->routeIs('profile'),
                ])
                :class="sidebarCollapsed ? 'justify-center !px-0' : ''"
                title="Profile"
            >
                <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="8" r="4" /><path stroke-linecap="round" stroke-linejoin="round" d="M4 21a8 8 0 0 1 16 0" /></svg>
                <span x-show="! sidebarCollapsed" x-transition.opacity class="whitespace-nowrap">Profile</span>
            </a>

            <a
                href="{{ route('settings') }}"
                wire:navigate
                x-on:click="sidebarOpen = false"
                @if (request()->routeIs('settings')) aria-current="page" @endif
                @class([
                    'flex items-center gap-3 overflow-hidden rounded-xl px-3 py-2.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600',
                    'bg-white font-semibold text-slate-900 shadow-soft [&>svg]:text-indigo-500' => request()->routeIs('settings'),
                    'text-slate-600 hover:bg-slate-200/70 hover:text-slate-900' => ! request()->routeIs('settings'),
                ])
                :class="sidebarCollapsed ? 'justify-center !px-0' : ''"
                title="Settings"
            >
                <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h9m4 0h3M4 12h3m4 0h9M4 18h9m4 0h3" /><circle cx="15" cy="6" r="2" /><circle cx="9" cy="12" r="2" /><circle cx="15" cy="18" r="2" /></svg>
                <span x-show="! sidebarCollapsed" x-transition.opacity class="whitespace-nowrap">Settings</span>
            </a>
        </nav>

        <div class="shrink-0 p-3">
            <div class="flex items-center gap-3 overflow-hidden rounded-2xl bg-slate-200/60 px-2.5 py-2.5" :class="sidebarCollapsed ? 'justify-center !px-0' : ''">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-indigo-500 text-sm font-semibold text-white" title="{{ auth()->user()->name }}">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                <span x-show="! sidebarCollapsed" x-transition.opacity class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-medium text-slate-900">{{ auth()->user()->name }}</span>
                    <span class="block truncate text-xs text-slate-500">{{ auth()->user()->email }}</span>
                </span>
            </div>
        </div>
    </aside>
</div>
