<?php

namespace App\Http\Controllers;

use App\Actions\Invitations\AcceptInvitation;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Handles the link in an invitation email. Guests are sent to sign up or log in
 * first; the token waits in their session and is used right after.
 */
class AcceptInvitationLink extends Controller
{
    public function __invoke(Request $request, AcceptInvitation $acceptInvitation, string $token): RedirectResponse|Response
    {
        $invitation = Invitation::findPendingByToken($token);

        if ($invitation === null) {
            return response()->view('pages.invitation-invalid', [
                'reason' => 'This invitation link has expired, was replaced by a newer one, or was already used. Ask the person who invited you to send a new one.',
            ], 404);
        }

        $user = $request->user();

        if ($user === null) {
            $request->session()->put('invitation_token', $token);
            $hasAccount = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($invitation->email)])->exists();

            return $hasAccount
                ? redirect()->route('login')->with('status', 'Log in to accept your invitation to '.$invitation->targetName().'.')
                : redirect()->route('register', ['email' => $invitation->email]);
        }

        if (! $acceptInvitation->handle($invitation, $user)) {
            return response()->view('pages.invitation-invalid', [
                'reason' => 'This invitation was sent to a different email address. Log in with that address to accept it.',
            ], 403);
        }

        return redirect()->to(self::destination($invitation))
            ->with('status', 'Welcome to '.$invitation->targetName().'!');
    }

    /**
     * Where to land after accepting: the team page or the project.
     */
    public static function destination(Invitation $invitation): string
    {
        return $invitation->team_id !== null
            ? route('teams.show', $invitation->team_id)
            : route('projects.show', (int) $invitation->project_id);
    }
}
