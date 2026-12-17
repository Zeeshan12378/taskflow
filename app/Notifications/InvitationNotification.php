<?php

namespace App\Notifications;

use App\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email that carries an invitation link. The plain token only exists here
 * and in the link; the database keeps its hash.
 */
class InvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Invitation $invitation,
        public string $token,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $inviterName = $this->invitation->inviter?->name ?? 'A teammate';
        $targetName = $this->invitation->targetName();

        return (new MailMessage)
            ->subject($inviterName.' invited you to '.$targetName.' on '.config('app.name'))
            ->greeting('You’re invited!')
            ->line($inviterName.' invited you to join '.$targetName.' as '.mb_strtolower($this->invitation->role->label()).'.')
            ->line($this->invitation->role->description())
            ->action('Accept invitation', route('invitations.accept', $this->token))
            ->line('This link expires in '.Invitation::VALID_FOR_DAYS.' days. If you weren’t expecting it, you can ignore this email.');
    }
}
