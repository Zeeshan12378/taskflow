<?php

use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

new class extends Component
{
    public bool $linkSent = false;

    public function resendVerificationEmail(): void
    {
        $user = auth()->user();

        if ($user === null || $user->hasVerifiedEmail()) {
            return;
        }

        $throttleKey = 'verify-email|'.$user->id;

        if (RateLimiter::tooManyAttempts($throttleKey, 1)) {
            $this->addError('verification', 'A link was sent recently. You can ask for another in '.RateLimiter::availableIn($throttleKey).' seconds.');

            return;
        }

        RateLimiter::hit($throttleKey, 60);

        $user->sendEmailVerificationNotification();

        $this->linkSent = true;
    }
};
?>

<div>
    @if (auth()->user() && ! auth()->user()->hasVerifiedEmail())
        <div role="status" class="flex flex-col gap-2 border-b border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
            <p>
                @if ($linkSent)
                    A new verification link is on its way to {{ auth()->user()->email }}.
                @else
                    Please confirm your email address. We sent a link to {{ auth()->user()->email }}.
                @endif
                @error('verification')
                    <span class="block text-red-700 dark:text-red-300">{{ $message }}</span>
                @enderror
            </p>

            <button
                type="button"
                wire:click="resendVerificationEmail"
                wire:loading.attr="disabled"
                class="shrink-0 self-start rounded-lg border border-amber-300 bg-white px-3 py-1.5 font-medium text-amber-900 transition hover:bg-amber-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-600 disabled:opacity-60 sm:self-auto dark:border-amber-500/40 dark:bg-transparent dark:text-amber-200 dark:hover:bg-amber-500/10"
            >
                Resend link
            </button>
        </div>
    @endif
</div>
