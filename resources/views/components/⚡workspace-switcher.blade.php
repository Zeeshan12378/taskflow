<?php

use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    #[Computed]
    public function teams()
    {
        return auth()->user()->teams()->orderBy('name')->get(['teams.id', 'teams.name']);
    }

    #[Computed]
    public function current()
    {
        return auth()->user()->currentWorkspace();
    }

    /**
     * Opens a team's workspace, or every workspace when no team is given.
     */
    public function switchTo(?int $teamId = null): void
    {
        abort_unless(auth()->user()->switchWorkspace($teamId), 403);

        $this->redirectRoute('dashboard', navigate: true);
    }
};
?>

<div x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false" class="relative" x-show="! sidebarCollapsed">
    <button
        type="button"
        x-on:click="open = ! open"
        x-bind:aria-expanded="open.toString()"
        aria-haspopup="listbox"
        aria-label="Switch workspace, current: {{ $this->current?->name ?? 'All workspaces' }}"
        class="flex w-full items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-left text-sm transition hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 dark:border-white/10 dark:bg-white/5 dark:hover:bg-white/10"
    >
        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-gradient-to-br from-indigo-500 to-violet-600 text-xs font-bold text-white" aria-hidden="true">{{ $this->current ? strtoupper(mb_substr($this->current->name, 0, 1)) : '∞' }}</span>
        <span class="min-w-0 flex-1">
            <span class="block text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">Workspace</span>
            <span class="block truncate font-semibold text-slate-900 dark:text-white">{{ $this->current?->name ?? 'All workspaces' }}</span>
        </span>
        <svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 3a.75.75 0 0 1 .55.24l3.25 3.5a.75.75 0 1 1-1.1 1.02L10 4.85 7.3 7.76a.75.75 0 0 1-1.1-1.02l3.25-3.5A.75.75 0 0 1 10 3Zm-3.76 9.2a.75.75 0 0 1 1.06.04l2.7 2.91 2.7-2.91a.75.75 0 1 1 1.1 1.02l-3.25 3.5a.75.75 0 0 1-1.1 0l-3.25-3.5a.75.75 0 0 1 .04-1.06Z" clip-rule="evenodd" /></svg>
    </button>

    <div x-cloak x-show="open" x-transition.opacity class="absolute left-0 right-0 z-20 mt-2 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg dark:border-white/10 dark:bg-[#1d2840]">
        <ul role="listbox" aria-label="Workspaces" class="max-h-72 overflow-y-auto">
            <li role="option" aria-selected="{{ $this->current === null ? 'true' : 'false' }}">
                <button type="button" wire:click="switchTo(null)" @class(['flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-slate-50 dark:hover:bg-white/10', 'font-semibold text-indigo-700 dark:text-indigo-300' => $this->current === null, 'text-slate-700 dark:text-slate-200' => $this->current !== null])>
                    <span>All workspaces</span>@if ($this->current === null)<span aria-hidden="true">✓</span>@endif
                </button>
            </li>
            @foreach ($this->teams as $team)
                <li role="option" wire:key="workspace-{{ $team->id }}" aria-selected="{{ $this->current?->id === $team->id ? 'true' : 'false' }}">
                    <button type="button" wire:click="switchTo({{ $team->id }})" @class(['flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-slate-50 dark:hover:bg-white/10', 'font-semibold text-indigo-700 dark:text-indigo-300' => $this->current?->id === $team->id, 'text-slate-700 dark:text-slate-200' => $this->current?->id !== $team->id])>
                        <span class="truncate">{{ $team->name }}</span>@if ($this->current?->id === $team->id)<span aria-hidden="true">✓</span>@endif
                    </button>
                </li>
            @endforeach
        </ul>
        <a href="{{ route('teams.index') }}" wire:navigate class="block border-t border-slate-100 px-3 py-2 text-xs font-medium text-indigo-600 hover:bg-slate-50 dark:border-white/10 dark:text-indigo-300 dark:hover:bg-white/10">Create or manage teams</a>
    </div>
</div>
