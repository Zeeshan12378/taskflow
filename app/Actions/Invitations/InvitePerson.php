<?php

namespace App\Actions\Invitations;

use App\Enums\Role;
use App\Models\Invitation;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Emails an invitation to someone without an account. Inviting the same
 * address again replaces the earlier link, so only the newest one works.
 */
class InvitePerson
{
    public function handle(Team|Project $target, string $email, Role $role, User $inviter): Invitation
    {
        $token = Str::random(48);
        $column = $target instanceof Team ? 'team_id' : 'project_id';
        $email = mb_strtolower(trim($email));

        $invitation = DB::transaction(function () use ($target, $column, $email, $role, $inviter, $token): Invitation {
            Invitation::query()->pending()->where($column, $target->getKey())->where('email', $email)->delete();

            return Invitation::query()->create([
                $column => $target->getKey(),
                'email' => $email,
                'role' => $role,
                'token_hash' => Invitation::hashToken($token),
                'invited_by' => $inviter->id,
                'expires_at' => now()->addDays(Invitation::VALID_FOR_DAYS),
            ]);
        });

        Notification::route('mail', $email)->notify(new InvitationNotification($invitation, $token));

        return $invitation;
    }
}
