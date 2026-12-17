<?php

use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Reset your password · TaskFlow')] class extends Component
{
    public string $email = '';

    public ?string $statusMessage = null;

    public function sendResetLink(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $throttleKey = 'forgot-password|'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $this->addError('email', 'Too many reset requests. Please try again in '.RateLimiter::availableIn($throttleKey).' seconds.');

            return;
        }

        RateLimiter::hit($throttleKey, 60);

        $status = Password::sendResetLink(['email' => $this->email]);

        if ($status === Password::RESET_THROTTLED) {
            $this->addError('email', __($status));

            return;
        }

        // The same message is shown whether or not the address has an account,
        // so the form cannot be used to find out who is registered.
        $this->statusMessage = 'If an account exists for that address, a link to reset the password is on its way.';
        $this->reset('email');
    }
};
?>

<div class="relative flex min-h-screen items-center justify-center overflow-hidden bg-slate-50 px-4 py-10 sm:px-6 lg:px-8 dark:bg-slate-950">
    <div aria-hidden="true" class="pointer-events-none absolute inset-0 overflow-hidden">
        <div class="absolute -right-32 -top-40 h-96 w-96 rounded-full bg-indigo-100/70 blur-3xl dark:bg-indigo-500/10"></div>
        <div class="absolute -bottom-40 -left-32 h-96 w-96 rounded-full bg-blue-100/70 blur-3xl dark:bg-blue-500/10"></div>
    </div>

    <div class="relative w-full max-w-md">
        <div class="flex flex-col items-center text-center">
            <a href="/" aria-label="TaskFlow home" class="inline-flex rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-4 dark:focus-visible:ring-offset-slate-950">
                <x-brand-logo variant="full" class="h-auto w-56" />
            </a>

            <h1 class="mt-7 text-3xl font-bold tracking-tight text-slate-900 dark:text-white">Forgot your password?</h1>

            <p class="mt-2 max-w-sm text-sm leading-6 text-slate-500 dark:text-slate-400">
                Enter the email address you signed up with and we'll send you a link to choose a new password.
            </p>
        </div>

        <div class="mt-8 rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8 dark:border-slate-800 dark:bg-slate-900">
            @if ($statusMessage)
                <p role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300">
                    {{ $statusMessage }}
                </p>
            @endif

            <form wire:submit="sendResetLink" class="space-y-5">
                <div>
                    <label for="email" class="block text-sm font-medium text-slate-900 dark:text-slate-200">
                        Email address
                    </label>

                    <input
                        id="email"
                        type="email"
                        wire:model="email"
                        autocomplete="email"
                        inputmode="email"
                        autofocus
                        required
                        placeholder="you@example.com"
                        @error('email') aria-describedby="email-error" aria-invalid="true" @enderror
                        @class([
                            'mt-1.5 block w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:ring-4 dark:bg-slate-950 dark:text-white dark:placeholder:text-slate-500',
                            'border-slate-300 focus:border-indigo-600 focus:ring-indigo-600/10 dark:border-slate-700 dark:focus:border-indigo-400 dark:focus:ring-indigo-400/10' => ! $errors->has('email'),
                            'border-red-300 focus:border-red-500 focus:ring-red-500/10 dark:border-red-500/60' => $errors->has('email'),
                        ])
                    >

                    @error('email')
                        <p id="email-error" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="sendResetLink"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 dark:focus-visible:ring-offset-slate-900"
                >
                    <span wire:loading wire:target="sendResetLink" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white"></span>

                    <span wire:loading.remove wire:target="sendResetLink">Email me a reset link</span>
                    <span wire:loading wire:target="sendResetLink">Sending...</span>
                </button>
            </form>
        </div>

        <p class="mt-6 text-center text-sm text-slate-600 dark:text-slate-400">
            Remembered it?
            <a href="{{ route('login') }}" class="font-semibold text-indigo-600 transition hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300 focus:outline-none focus-visible:underline">
                Back to sign in
            </a>
        </p>
    </div>
</div>
