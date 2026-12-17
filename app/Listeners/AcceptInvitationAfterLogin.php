<?php

namespace App\Listeners;

use App\Actions\Invitations\AcceptInvitation;
use App\Http\Controllers\AcceptInvitationLink;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Auth\Events\Login;

/**
 * Finishes an invitation that a guest opened before signing up or logging in.
 * It only applies when the account's email matches the invited address.
 */
class AcceptInvitationAfterLogin
{
    public function __construct(private AcceptInvitation $acceptInvitation) {}

    public function handle(Login $event): void
    {
        if (! app()->bound('session') || ! $event->user instanceof User) {
            return;
        }

        $token = session()->pull('invitation_token');
        $invitation = is_string($token) ? Invitation::findPendingByToken($token) : null;

        if ($invitation !== null && $this->acceptInvitation->handle($invitation, $event->user)) {
            session()->put('url.intended', AcceptInvitationLink::destination($invitation));
            session()->flash('status', 'Welcome to '.$invitation->targetName().'!');
        }
    }
}
