<?php

namespace App\Actions\Invitations;

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Gives the invited person the role from their invitation. Someone who already
 * has access keeps their current role.
 */
class AcceptInvitation
{
    public function handle(Invitation $invitation, User $user): bool
    {
        if (! $invitation->isFor($user) || $invitation->accepted_at !== null || $invitation->expires_at->isPast()) {
            return false;
        }

        DB::transaction(function () use ($invitation, $user): void {
            $members = $invitation->team?->members() ?? $invitation->project?->members();

            if ($members !== null && ! (clone $members)->whereKey($user->id)->exists()) {
                $members->attach($user->id, ['role' => $invitation->role->value]);
            }

            $invitation->update(['accepted_at' => now()]);
        });

        return true;
    }
}
