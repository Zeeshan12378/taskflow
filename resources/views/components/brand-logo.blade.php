@props(['variant' => 'full'])

@php
    $variant = in_array($variant, ['full', 'icon'], true) ? $variant : 'full';
    $alt = $variant === 'full' ? 'Orbitask — Plan, Organize, Get Things Done' : 'Orbitask';
@endphp

<img
    src="{{ asset("images/brand/orbitask-{$variant}-light.svg") }}"
    alt="{{ $alt }}"
    {{ $attributes->class('dark:hidden') }}
>
<img
    src="{{ asset("images/brand/orbitask-{$variant}-dark.svg") }}"
    alt="{{ $alt }}"
    {{ $attributes->class('hidden dark:block') }}
>
