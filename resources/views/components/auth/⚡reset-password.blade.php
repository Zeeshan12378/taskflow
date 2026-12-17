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

new #[Layout('layouts.app')] #[Title('Choose a new password · Orbitasks')] class extends Component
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

<x-auth-shell tint="persimmon">
    <div class="relative w-full max-w-md">
        <div class="flex flex-col items-center text-center">
            <a href="/" aria-label="Orbitasks home" class="inline-flex rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-4">
                <x-brand-logo variant="full" class="h-auto w-56" />
            </a>

            <h1 class="mt-8 text-4xl font-extrabold tracking-tight text-slate-900">Choose a new password</h1>

            <p class="mt-2 max-w-sm text-sm leading-6 text-slate-500">
                Use at least 8 characters. You'll sign in with it afterwards.
            </p>
        </div>

        <div class="mt-8 rounded-3xl border border-slate-200 bg-white p-6 shadow-soft sm:p-8">
            <form wire:submit="resetPassword" class="space-y-5">
                @foreach ([
                    ['id' => 'email', 'label' => 'Email address', 'type' => 'email', 'autocomplete' => 'email'],
                    ['id' => 'password', 'label' => 'New password', 'type' => 'password', 'autocomplete' => 'new-password'],
                    ['id' => 'password_confirmation', 'label' => 'Confirm new password', 'type' => 'password', 'autocomplete' => 'new-password'],
                ] as $field)
                    <div>
                        <label for="{{ $field['id'] }}" class="block text-sm font-medium text-slate-900">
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
                                'mt-1.5 block w-full rounded-xl border bg-white px-4 py-3 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:ring-4',
                                'border-slate-200 focus:border-indigo-500 focus:ring-indigo-500/15' => ! $errors->has($field['id']),
                                'border-red-300 focus:border-red-500 focus:ring-red-500/10' => $errors->has($field['id']),
                            ])
                        >

                        @error($field['id'])
                            <p id="{{ $field['id'] }}-error" class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach

                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="resetPassword"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-full bg-indigo-600 px-4 py-3.5 text-sm font-semibold text-white shadow-[0_12px_28px_-12px_rgb(228_87_46/0.7)] transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <span wire:loading wire:target="resetPassword" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white"></span>

                    <span wire:loading.remove wire:target="resetPassword">Reset password</span>
                    <span wire:loading wire:target="resetPassword">Saving...</span>
                </button>
            </form>
        </div>
    </div>
</x-auth-shell>
