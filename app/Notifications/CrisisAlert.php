<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Pulse handed over a crisis and the on-call text couldn't go (no number set, texting off or paused,
 * or the text failed): the clinic's admins are emailed instead, at once. What the text would say: the
 * kind of crisis, the time and the number to call back. No name, nothing the caller said.
 */
class CrisisAlert extends Notification
{
    public function __construct(public string $clinic, public string $what, public string $at, public ?string $callBack, public string $whyNotTexted) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->error()
            ->subject("URGENT · {$this->clinic}: Pulse took a call about {$this->what}")
            ->line("Pulse took a call about {$this->what} at {$this->at} and read the 988/911 script.")
            ->line($this->callBack ? "Call back: {$this->callBack}." : 'The caller left no number.')
            ->line("This came by email because the on-call text couldn't go: {$this->whyNotTexted}")
            ->action('Open the inbox', route('inbox'));
    }
}
