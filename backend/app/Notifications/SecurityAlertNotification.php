<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Security notice, e.g. password changed or all sessions revoked. */
class SecurityAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $summary)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return $notifiable->email ? ['mail', 'database'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Skillsman security notice')
            ->line($this->summary)
            ->line('If this was not you, reset your password and contact Skillsman support.');
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => 'security', 'message' => $this->summary];
    }
}
