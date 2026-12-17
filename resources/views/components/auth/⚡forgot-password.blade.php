<?php

use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Reset your password · Orbitasks')] class extends Component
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

<x-auth-shell tint="persimmon">
    <div class="relative w-full max-w-md">
        <div class="flex flex-col items-center text-center">
            <a href="/" aria-label="Orbitasks home" class="inline-flex rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-4">
                <x-brand-logo variant="full" class="h-auto w-56" />
            </a>

            <h1 class="mt-8 text-4xl font-extrabold tracking-tight text-slate-900">Forgot your password?</h1>

            <p class="mt-2 max-w-sm text-sm leading-6 text-slate-500">
                Enter the email address you signed up with and we'll send you a link to choose a new password.
            </p>
        </div>

        <div class="mt-8 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft sm:p-8">
            @if ($statusMessage)
                <p role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-sm text-emerald-800">
                    {{ $statusMessage }}
                </p>
            @endif

            <form wire:submit="sendResetLink" class="space-y-5">
                <div>
                    <label for="email" class="block text-sm font-medium text-slate-900">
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
                            'mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:ring-4',
                            'border-slate-200 focus:border-indigo-500 focus:ring-indigo-500/15' => ! $errors->has('email'),
                            'border-red-300 focus:border-red-500 focus:ring-red-500/10' => $errors->has('email'),
                        ])
                    >

                    @error('email')
                        <p id="email-error" class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="sendResetLink"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-full bg-indigo-600 px-4 py-3.5 text-sm font-semibold text-white shadow-[0_12px_28px_-12px_rgb(228_87_46/0.7)] transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <span wire:loading wire:target="sendResetLink" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white"></span>

                    <span wire:loading.remove wire:target="sendResetLink">Email me a reset link</span>
                    <span wire:loading wire:target="sendResetLink">Sending...</span>
                </button>
            </form>
        </div>

        <p class="mt-6 text-center text-sm text-slate-600">
            Remembered it?
            <a href="{{ route('login') }}" class="font-semibold text-indigo-600 transition hover:text-indigo-700 focus:outline-none focus-visible:underline">
                Back to sign in
            </a>
        </p>
    </div>
</x-auth-shell>
