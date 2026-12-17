<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Orbitasks · Plan, Organize, Get Things Done')</title>
    <meta name="description" content="Plan projects, organize tasks, and move work forward with Orbitasks.">
    <meta property="og:title" content="Orbitasks">
    <meta property="og:description" content="Every task, in its orbit. Plan on boards, ship in cycles, and see what needs you today.">
    <meta property="og:image" content="{{ asset('images/brand/orbitasks-og.png') }}">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <meta name="theme-color" content="#FBF6EE">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <header class="sticky top-0 z-40 border-b border-slate-200/70 bg-slate-50/85 backdrop-blur-xl">
        <nav x-data="{ open: false }" class="mx-auto flex max-w-7xl items-center justify-between px-5 py-3.5 sm:px-8 lg:px-10" aria-label="Main navigation">
            <div class="flex items-center gap-2 sm:gap-3">
                <a href="{{ route('home') }}" class="inline-flex rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600" aria-label="Orbitasks home">
                    <x-brand-logo variant="full" class="h-auto w-36 sm:w-40" />
                </a>
            </div>

            <div class="hidden items-center gap-8 md:flex">
                <a href="{{ route('home') }}" @class(['text-sm font-medium transition hover:text-indigo-600', 'text-indigo-600'=> request()->routeIs('home'), 'text-slate-600'=> ! request()->routeIs('home')])>Home</a>
                <a href="{{ route('features') }}" @class(['text-sm font-medium transition hover:text-indigo-600', 'text-indigo-600'=> request()->routeIs('features'), 'text-slate-600'=> ! request()->routeIs('features')])>Features</a>
                <a href="{{ route('about') }}" @class(['text-sm font-medium transition hover:text-indigo-600', 'text-indigo-600'=> request()->routeIs('about'), 'text-slate-600'=> ! request()->routeIs('about')])>About</a>
                <a href="{{ route('ai') }}" @class(['inline-flex items-center gap-1.5 text-sm font-medium transition hover:text-indigo-600', 'text-indigo-600'=> request()->routeIs('ai'), 'text-slate-600'=> ! request()->routeIs('ai')])>AI <span class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-amber-900">Soon</span></a>
            </div>

            <div class="flex items-center gap-2">
                <div class="hidden items-center gap-3 md:flex">
                    @auth
                    <a href="{{ route('dashboard') }}" class="rounded-full px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-100">Dashboard</a>
                @else
                    <a href="{{ route('login') }}" class="rounded-full px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-100">Log in</a>
                    <a href="{{ route('register') }}" class="rounded-full bg-slate-900 px-5 py-2 text-sm font-semibold text-slate-50 transition hover:bg-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2">Get started free</a>
                    @endauth
                </div>


                <button type="button" class="inline-flex h-10 w-10 items-center justify-center rounded-lg text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 md:hidden" x-on:click="open = !open" x-bind:aria-expanded="open.toString()" aria-controls="mobile-marketing-menu" aria-label="Toggle navigation menu">
                <svg x-show="!open" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
                <svg x-cloak x-show="open" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="m6 6 12 12M18 6 6 18" /></svg>
                </button>
            </div>

            <div x-cloak x-show="open" x-transition id="mobile-marketing-menu" class="absolute inset-x-0 top-full border-b border-slate-200 bg-white p-4 shadow-lg md:hidden">
                <div class="mx-auto flex max-w-7xl flex-col gap-1">
                    <a href="{{ route('home') }}" class="rounded-lg px-3 py-2.5 text-sm font-medium hover:bg-slate-100">Home</a>
                    <a href="{{ route('features') }}" class="rounded-lg px-3 py-2.5 text-sm font-medium hover:bg-slate-100">Features</a>
                    <a href="{{ route('about') }}" class="rounded-lg px-3 py-2.5 text-sm font-medium hover:bg-slate-100">About</a>
                    <a href="{{ route('ai') }}" class="rounded-lg px-3 py-2.5 text-sm font-medium hover:bg-slate-100">AI (coming soon)</a>
                    <div class="mt-2 grid grid-cols-2 gap-2 border-t border-slate-200 pt-3">
                        @auth
                            <a href="{{ route('dashboard') }}" class="rounded-lg border border-slate-200 px-3 py-2.5 text-center text-sm font-semibold">Dashboard</a>
                        @else
                            <a href="{{ route('login') }}" class="rounded-lg border border-slate-200 px-3 py-2.5 text-center text-sm font-semibold">Log in</a>
                            <a href="{{ route('register') }}" class="rounded-full bg-indigo-600 px-3 py-2.5 text-center text-sm font-semibold text-white">Get started</a>
                        @endauth
                    </div>
                </div>
            </div>
        </nav>
    </header>

    <main>
        @yield('content')
    </main>

    <footer class="border-t border-slate-200">
        <div class="mx-auto flex max-w-7xl flex-col gap-4 px-5 py-7 sm:flex-row sm:items-center sm:justify-between sm:px-8 lg:px-10">
            <div class="flex items-center gap-3">
                <x-brand-logo variant="icon" class="h-8 w-8" />
                <span class="text-sm text-slate-500">© {{ date('Y') }} Orbitasks. Every task, in its orbit.</span>
            </div>
            <div class="flex gap-5 text-sm text-slate-500">
                <a href="{{ route('features') }}" class="hover:text-indigo-600">Features</a>
                <a href="{{ route('about') }}" class="hover:text-indigo-600">About</a>
                <a href="{{ route('ai') }}" class="hover:text-indigo-600">AI (coming soon)</a>
                <a href="{{ route('login') }}" class="hover:text-indigo-600">Log in</a>
            </div>
        </div>
    </footer>
    @livewireScripts
</body>
</html>
