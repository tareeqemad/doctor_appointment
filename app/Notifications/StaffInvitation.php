<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A clinic added someone to its team. New to Vistora: a link to choose their password (the invites
 * broker: a week to open it). Already has an account (another clinic): a note to sign in as usual.
 * Nothing about a patient.
 */
class StaffInvitation extends Notification
{
    use Queueable;

    /** @param  ?string  $passwordLink  null when they already have a password */
    public function __construct(public string $clinic, public string $invitedBy, public ?string $passwordLink) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("You're invited to {$this->clinic} on Vistora")
            ->line("{$this->invitedBy} added you to {$this->clinic}'s team on Vistora.");

        return $this->passwordLink
            ? $mail->action('Choose your password', $this->passwordLink)->line('This link works for 7 days. If it runs out, ask for a new one.')
            : $mail->action('Sign in', route('login'))->line('Sign in with your usual email and password; you can switch clinics from your name at the top.');
    }
}
