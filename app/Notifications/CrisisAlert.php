<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Something urgent for a clinician (Pulse handed over a crisis, or a client answered a safety question
 * on a questionnaire) and the on-call text couldn't go (no number set, texting off or paused, or the text
 * failed): the clinic's admins are emailed instead, at once. What the text would say: what happened, when,
 * and the number to call back if there is one. No name, nothing the client said or answered.
 */
class CrisisAlert extends Notification
{
    /** @param  list<string>  $lines */
    public function __construct(public string $clinic, public string $subject, public array $lines, public string $whyNotTexted) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->error()->subject("URGENT · {$this->clinic}: {$this->subject}");
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail
            ->line("This came by email because the on-call text couldn't go: {$this->whyNotTexted}")
            ->action('Open the inbox', route('inbox'));
    }
}
