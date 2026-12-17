<?php

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Choose a new password · TaskFlow')] class extends Component
{
    #[Locked]
    public string $token = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');
    }

    public function resetPassword(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::reset(
            [
                'email' => $this->email,
                'password' => $this->password,
                'password_confirmation' => $this->password_confirmation,
                'token' => $this->token,
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            $this->addError('email', __($status));

            return;
        }

        session()->flash('status', 'Your password has been reset. Sign in with your new password.');

        $this->redirectRoute('login');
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

            <h1 class="mt-7 text-3xl font-bold tracking-tight text-slate-900 dark:text-white">Choose a new password</h1>

            <p class="mt-2 max-w-sm text-sm leading-6 text-slate-500 dark:text-slate-400">
                Use at least 8 characters. You'll sign in with it afterwards.
            </p>
        </div>

        <div class="mt-8 rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8 dark:border-slate-800 dark:bg-slate-900">
            <form wire:submit="resetPassword" class="space-y-5">
                @foreach ([
                    ['id' => 'email', 'label' => 'Email address', 'type' => 'email', 'autocomplete' => 'email'],
                    ['id' => 'password', 'label' => 'New password', 'type' => 'password', 'autocomplete' => 'new-password'],
                    ['id' => 'password_confirmation', 'label' => 'Confirm new password', 'type' => 'password', 'autocomplete' => 'new-password'],
                ] as $field)
                    <div>
                        <label for="{{ $field['id'] }}" class="block text-sm font-medium text-slate-900 dark:text-slate-200">
                            {{ $field['label'] }}
                        </label>

                        <input
                            id="{{ $field['id'] }}"
                            type="{{ $field['type'] }}"
                            wire:model="{{ $field['id'] }}"
                            autocomplete="{{ $field['autocomplete'] }}"
                            required
                            @error($field['id']) aria-describedby="{{ $field['id'] }}-error" aria-invalid="true" @enderror
                            @class([
                                'mt-1.5 block w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:ring-4 dark:bg-slate-950 dark:text-white dark:placeholder:text-slate-500',
                                'border-slate-300 focus:border-indigo-600 focus:ring-indigo-600/10 dark:border-slate-700 dark:focus:border-indigo-400 dark:focus:ring-indigo-400/10' => ! $errors->has($field['id']),
                                'border-red-300 focus:border-red-500 focus:ring-red-500/10 dark:border-red-500/60' => $errors->has($field['id']),
                            ])
                        >

                        @error($field['id'])
                            <p id="{{ $field['id'] }}-error" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach

                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="resetPassword"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 dark:focus-visible:ring-offset-slate-900"
                >
                    <span wire:loading wire:target="resetPassword" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white"></span>

                    <span wire:loading.remove wire:target="resetPassword">Reset password</span>
                    <span wire:loading wire:target="resetPassword">Saving...</span>
                </button>
            </form>
        </div>
    </div>
</div>
