<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_links_to_password_reset(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('password.request'), false);
    }

    public function test_reset_link_is_emailed_to_a_registered_user(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'ada@example.com']);

        Livewire::test('auth.forgot-password')
            ->set('email', 'ada@example.com')
            ->call('sendResetLink')
            ->assertHasNoErrors()
            ->assertSee('If an account exists for that address');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_request_does_not_reveal_whether_an_account_exists(): void
    {
        Notification::fake();

        Livewire::test('auth.forgot-password')
            ->set('email', 'nobody@example.com')
            ->call('sendResetLink')
            ->assertHasNoErrors()
            ->assertSee('If an account exists for that address');

        Notification::assertNothingSent();
    }

    public function test_reset_requests_are_rate_limited(): void
    {
        Notification::fake();

        foreach (range(1, 5) as $number) {
            Livewire::test('auth.forgot-password')
                ->set('email', "person{$number}@example.com")
                ->call('sendResetLink')
                ->assertHasNoErrors();
        }

        Livewire::test('auth.forgot-password')
            ->set('email', 'person6@example.com')
            ->call('sendResetLink')
            ->assertHasErrors(['email'])
            ->assertSee('Too many reset requests');
    }

    public function test_user_can_choose_a_new_password_with_a_valid_token(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'old-password']);
        $token = Password::createToken($user);

        $this->get(route('password.reset', ['token' => $token, 'email' => 'ada@example.com']))
            ->assertOk()
            ->assertSee('Choose a new password');

        Livewire::withQueryParams(['email' => 'ada@example.com'])
            ->test('auth.reset-password', ['token' => $token])
            ->assertSet('email', 'ada@example.com')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
        $this->assertGuest();
    }

    public function test_an_invalid_token_does_not_change_the_password(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'old-password']);

        Livewire::test('auth.reset-password', ['token' => 'not-a-real-token'])
            ->set('email', 'ada@example.com')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('resetPassword')
            ->assertHasErrors(['email']);

        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }

    public function test_signed_in_users_cannot_open_the_reset_pages(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('password.request'))
            ->assertRedirect(route('dashboard'));
    }
}
