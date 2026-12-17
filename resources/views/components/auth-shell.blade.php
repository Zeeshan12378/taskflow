@props(['tint' => 'persimmon'])

@php
    $panelClass = $tint === 'moss' ? 'bg-emerald-100' : 'bg-indigo-100';
@endphp

<div class="flex min-h-screen bg-slate-50 p-3 sm:p-4">
    <div class="flex flex-1 items-center justify-center px-4 py-10 sm:px-8">
        {{ $slot }}
    </div>

    <div @class(['relative hidden w-[44%] max-w-xl overflow-hidden rounded-[2rem] lg:flex lg:flex-col lg:justify-end lg:p-10', $panelClass]) aria-hidden="true">
        <svg class="absolute left-1/2 top-[38%] h-auto w-[115%] -translate-x-1/2 -translate-y-1/2" viewBox="0 0 560 560" fill="none">
            <circle cx="280" cy="280" r="96" fill="#E4572E" />
            <ellipse cx="280" cy="280" rx="230" ry="88" stroke="#2A211B" stroke-width="3" transform="rotate(-24 280 280)" />
            <ellipse cx="280" cy="280" rx="170" ry="60" stroke="#C2401B" stroke-width="2" stroke-dasharray="4 10" transform="rotate(18 280 280)" />
            <circle cx="483" cy="190" r="22" fill="#3F6B4E" />
            <circle cx="126" cy="328" r="14" fill="#F2B33D" />
            <circle cx="420" cy="330" r="9" fill="#B5653F" />
        </svg>
        <div class="relative rounded-3xl bg-white p-6 shadow-lift">
            <p class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Every task, in its orbit</p>
            <p class="mt-2 font-display text-xl font-bold text-slate-900">Plan on boards, ship in cycles, and see what needs you today.</p>
        </div>
    </div>
</div>
