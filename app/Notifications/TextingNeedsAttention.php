<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To a clinic's admins: its texting paused, or its Twilio balance is running low (CheckTexting). Why,
 * and what happens meanwhile. Nothing about a client.
 */
class TextingNeedsAttention extends Notification
{
    use Queueable;

    public function __construct(public string $clinic, public string $headline, public string $why, public string $meanwhile) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->clinic}: {$this->headline}")
            ->line($this->why)
            ->line($this->meanwhile)
            ->action('Open texting settings', route('settings.texting'));
    }
}
