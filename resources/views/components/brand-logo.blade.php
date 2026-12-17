@props(['variant' => 'full'])

@php
    $variant = in_array($variant, ['full', 'icon'], true) ? $variant : 'full';
@endphp

<img
    src="{{ asset("images/brand/orbitasks-{$variant}.svg") }}"
    alt="Orbitasks"
    {{ $attributes }}
>
