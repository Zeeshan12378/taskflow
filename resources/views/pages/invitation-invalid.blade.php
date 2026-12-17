@extends('layouts.marketing')

@section('title', 'Invitation · Orbitasks')

@section('content')
    <section class="mx-auto flex max-w-xl flex-col items-center px-5 py-24 text-center sm:px-8">
        <span class="text-xs font-bold uppercase tracking-[.16em] text-indigo-600">Invitation</span>
        <h1 class="mt-4 text-3xl font-bold tracking-tight text-slate-950">This link can’t be used</h1>
        <p class="mt-4 text-base leading-7 text-slate-600">{{ $reason }}</p>
        <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="mt-8 inline-flex min-h-11 items-center justify-center rounded-full bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">{{ auth()->check() ? 'Go to dashboard' : 'Log in' }}</a>
    </section>
@endsection
