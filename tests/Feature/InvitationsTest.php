<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Invitation;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class InvitationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_inviting_an_email_without_an_account_sends_an_invitation(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $team = $this->createTeam($owner);

        Livewire::actingAs($owner)
            ->test('teams.show', ['team' => $team->id])
            ->set('memberEmail', 'New.Person@example.com')
            ->set('memberRole', 'viewer')
            ->call('addMember')
            ->assertHasNoErrors()
            ->assertSee('Invitation sent to New.Person@example.com')
            ->assertSee('new.person@example.com');

        $invitation = Invitation::query()->sole();
        $this->assertSame('new.person@example.com', $invitation->email);
        $this->assertSame(Role::Viewer, $invitation->role);
        $this->assertSame($team->id, $invitation->team_id);
        $this->assertSame(Invitation::hashToken($this->sentToken()), $invitation->token_hash);
    }

    public function test_guest_opening_an_invitation_is_sent_to_register_with_the_email_filled_in(): void
    {
        Notification::fake();
        [$team, $token] = $this->inviteToTeam('guest@example.com');

        $this->get(route('invitations.accept', $token))
            ->assertRedirect(route('register', ['email' => 'guest@example.com']))
            ->assertSessionHas('invitation_token', $token);

        Livewire::withQueryParams(['email' => 'guest@example.com'])
            ->test('auth.register')
            ->assertSet('email', 'guest@example.com');
    }

    public function test_signing_in_with_the_invited_email_accepts_the_pending_invitation(): void
    {
        Notification::fake();
        [$team, $token] = $this->inviteToTeam('guest@example.com', Role::Viewer);
        $guest = User::factory()->create(['email' => 'guest@example.com']);

        session()->put('invitation_token', $token);
        Auth::login($guest);

        $this->assertSame(Role::Viewer, $team->fresh()->roleFor($guest));
        $this->assertNotNull(Invitation::query()->sole()->accepted_at);
        $this->assertSame(route('teams.show', $team), session('url.intended'));
    }

    public function test_signed_in_invitee_accepts_by_opening_the_link(): void
    {
        Notification::fake();
        [$team, $token] = $this->inviteToTeam('member@example.com');
        $invitee = User::factory()->create(['email' => 'member@example.com']);

        $this->actingAs($invitee)
            ->get(route('invitations.accept', $token))
            ->assertRedirect(route('teams.show', $team));

        $this->assertSame(Role::Member, $team->fresh()->roleFor($invitee));

        $this->actingAs($invitee)
            ->get(route('invitations.accept', $token))
            ->assertNotFound();
    }

    public function test_an_invitation_cannot_be_accepted_by_a_different_account(): void
    {
        Notification::fake();
        [$team, $token] = $this->inviteToTeam('member@example.com');
        $someoneElse = User::factory()->create();

        $this->actingAs($someoneElse)
            ->get(route('invitations.accept', $token))
            ->assertForbidden();

        session()->put('invitation_token', $token);
        Auth::login($someoneElse);

        $this->assertNull($team->fresh()->roleFor($someoneElse));
        $this->assertNull(Invitation::query()->sole()->accepted_at);
    }

    public function test_expired_and_revoked_invitations_do_not_work(): void
    {
        Notification::fake();
        [$team, $token] = $this->inviteToTeam('member@example.com');
        $owner = $team->owner;

        Invitation::query()->update(['expires_at' => now()->subMinute()]);
        $this->get(route('invitations.accept', $token))->assertNotFound();

        Invitation::query()->update(['expires_at' => now()->addDay()]);
        Livewire::actingAs($owner)
            ->test('teams.show', ['team' => $team->id])
            ->call('revokeInvitation', Invitation::query()->sole()->id)
            ->assertSee('Invitation revoked.');

        $this->get(route('invitations.accept', $token))->assertNotFound();
    }

    public function test_project_sharing_invites_people_without_an_account(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $project = $owner->projects()->create(['name' => 'Launch']);
        $project->statuses()->createMany(Project::DEFAULT_WORKFLOW_STATUSES);

        Livewire::actingAs($owner)
            ->test('projects.form', ['project' => $project->id])
            ->set('memberEmail', 'client@example.com')
            ->call('addMember')
            ->assertHasNoErrors();

        $invitee = User::factory()->create(['email' => 'client@example.com']);

        $this->actingAs($invitee)
            ->get(route('invitations.accept', $this->sentToken()))
            ->assertRedirect(route('projects.show', $project));

        $this->assertSame(Role::Member, $project->fresh()->roleFor($invitee));
    }

    /**
     * @return array{0: Team, 1: string}
     */
    private function inviteToTeam(string $email, Role $role = Role::Member): array
    {
        $owner = User::factory()->create();
        $team = $this->createTeam($owner);

        Livewire::actingAs($owner)
            ->test('teams.show', ['team' => $team->id])
            ->set('memberEmail', $email)
            ->set('memberRole', $role->value)
            ->call('addMember')
            ->assertHasNoErrors();

        auth()->logout();

        return [$team, $this->sentToken()];
    }

    private function sentToken(): string
    {
        $token = null;

        Notification::assertSentOnDemand(InvitationNotification::class, function (InvitationNotification $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        return (string) $token;
    }

    private function createTeam(User $owner): Team
    {
        $team = Team::query()->create(['owner_id' => $owner->id, 'name' => 'Test team']);
        $team->members()->attach($owner->id, ['role' => 'owner']);

        return $team;
    }
}
