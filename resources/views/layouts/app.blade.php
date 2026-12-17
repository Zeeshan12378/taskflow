<!DOCTYPE html>
<html
    lang="en"
>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <meta name="theme-color" content="#FBF6EE">

    <title>{{ $title ?? 'Orbitasks'}}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    @auth
        <div
            x-data="{ sidebarOpen: false, sidebarCollapsed: false }"
            x-on:keydown.escape.window="sidebarOpen = false"
            class="min-h-screen md:flex"
        >
            <x-app-sidebar />

            <div class="flex min-h-screen min-w-0 flex-1 flex-col">
                <header class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-slate-200/70 bg-slate-50/90 px-4 backdrop-blur-md sm:px-6 lg:px-8 md:h-20">
                    <div class="flex min-w-0 items-center gap-3">
                        <button
                            type="button"
                            x-on:click="sidebarCollapsed = ! sidebarCollapsed"
                            x-bind:aria-expanded="(! sidebarCollapsed).toString()"
                            x-bind:aria-label="sidebarCollapsed ? 'Expand sidebar': 'Collapse sidebar'"
                            aria-controls="app-sidebar"
                            class="hidden h-10 w-10 items-center justify-center rounded-full text-slate-600 transition hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 md:inline-flex"
                            title="Collapse or expand sidebar"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
                        </button>
                        <button
                            type="button"
                            x-on:click="sidebarOpen = ! sidebarOpen"
                            x-bind:aria-expanded="sidebarOpen.toString()"
                            x-bind:aria-label="sidebarOpen ? 'Close navigation menu': 'Open navigation menu'"
                            aria-controls="app-sidebar"
                            class="inline-flex h-10 w-10 items-center justify-center rounded-full text-slate-600 transition hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 md:hidden"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
                        </button>
                        <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center md:hidden">
                            <x-brand-logo variant="full" class="h-auto w-36" />
                        </a>
                        <div class="hidden md:block">
                            <p class="truncate text-xs font-medium uppercase tracking-wider text-slate-500">{{ auth()->user()->currentWorkspace()?->name ?? 'All workspaces'}}</p>
                            <h1 class="truncate font-display text-xl font-bold tracking-tight text-slate-900">{{ $title ?? 'Orbitasks'}}</h1>
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <livewire:quick-add />
                        <livewire:focus-mode />
                        <a href="{{ route('notifications.index') }}" wire:navigate aria-label="Notifications{{ auth()->user()->visibleUnreadNotifications()->exists() ? ', unread items': ''}}" @class(['relative inline-flex h-10 w-10 items-center justify-center rounded-full text-slate-600 transition hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600', 'bg-indigo-50 text-indigo-600'=> request()->routeIs('notifications.*')])>
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" /></svg>
                            @if (auth()->user()->visibleUnreadNotifications()->exists())
                                <span class="absolute right-1.5 top-1.5 h-2.5 w-2.5 rounded-full bg-indigo-500 ring-2 ring-slate-50"><span class="sr-only">Unread notifications</span></span>
                            @endif
                        </a>
                        <livewire:account.menu />
                    </div>
                </header>

                <div class="flex flex-1 flex-col pb-[calc(5rem+env(safe-area-inset-bottom))] md:pb-0">
                    @unless (auth()->user()->hasVerifiedEmail())
                        <livewire:account.verify-email-banner />
                    @endunless

                    {{ $slot }}

                    <footer class="mt-auto hidden px-6 py-5 text-center text-xs text-slate-500 md:block">
                        &copy; {{ date('Y') }} Orbitasks. All rights reserved.
                    </footer>
                </div>
            </div>

            <x-app-mobile-nav />
        </div>
    @else
        {{ $slot }}
    @endauth

    @livewireScripts
</body>
</html>
