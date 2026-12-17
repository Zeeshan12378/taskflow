<?php

use Livewire\Component;

/**
 * Focus mode toggle in the header: new notifications wait until focus ends.
 */
new class extends Component
{
    /**
     * Focus lengths offered, in minutes.
     */
    public const LENGTHS = [25, 50, 90];

    public function start(int $minutes): void
    {
        abort_unless(in_array($minutes, self::LENGTHS, true), 422);
        auth()->user()->startFocus($minutes);
    }

    public function end(): void
    {
        auth()->user()->endFocus();
        $this->redirect(request()->header('Referer') ?? route('dashboard'), navigate: true);
    }
};
?>

@php($user = auth()->user())
<div x-data="{ menu: false }" class="relative">
    @if ($user->isFocusing())
        <button type="button" wire:click="end" title="Notifications that arrive now wait until focus ends. Click to end focus." class="inline-flex h-10 items-center gap-2 rounded-full bg-emerald-50 px-3 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600">
            <span class="h-2 w-2 animate-pulse rounded-full bg-emerald-500" aria-hidden="true"></span>
            <span>Focus until <time datetime="{{ $user->focus_until->toIso8601String() }}" x-data x-text="new Date($el.getAttribute('datetime')).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })">{{ $user->focus_until->format('g:i A') }}</time></span>
            <span class="sr-only">. End focus</span>
        </button>
    @else
        <button type="button" x-on:click="menu = ! menu" x-bind:aria-expanded="menu.toString()" class="inline-flex h-10 items-center gap-2 rounded-full px-3 text-sm text-slate-600 transition hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="8" /><circle cx="12" cy="12" r="3" /></svg>
            <span class="hidden lg:inline">Focus</span>
        </button>
        <div x-show="menu" x-cloak x-transition x-on:click.outside="menu = false" class="absolute right-0 z-40 mt-2 w-60 rounded-2xl border border-slate-200 bg-white p-2 shadow-lift">
            <p class="px-3 py-2 text-xs text-slate-500">Hold new notifications while you work. Teammates see you're focusing.</p>
            @foreach ($this::LENGTHS as $minutes)
                <button type="button" wire:click="start({{ $minutes }})" x-on:click="menu = false" class="block w-full rounded-xl px-3 py-2 text-left text-sm text-slate-800 hover:bg-slate-100">Focus for {{ $minutes }} minutes</button>
            @endforeach
        </div>
    @endif
</div>
