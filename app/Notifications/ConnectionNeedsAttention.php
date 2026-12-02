<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To a clinic's admins: one of its own accounts needs them (Settings → Connected accounts): its texting
 * or email paused, or its Twilio balance running low. Why, what happens meanwhile, and the settings
 * page that fixes it (`$route`). Nothing about a client.
 */
class ConnectionNeedsAttention extends Notification
{
    use Queueable;

    public function __construct(public string $clinic, public string $headline, public string $why, public string $meanwhile, public string $route = 'settings.texting') {}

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
            ->action('Open the settings', route($this->route));
    }
}
