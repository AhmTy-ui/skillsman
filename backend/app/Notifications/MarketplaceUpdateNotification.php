<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Generic in-app (+ email) update about a request, quote, booking or verification case.
 * The payload holds identifiers and a short message only; no private job details.
 */
class MarketplaceUpdateNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $kind,
        private readonly string $message,
        private readonly string $path,
        private readonly array $refs = [],
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return $notifiable->email ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Skillsman: '.$this->message)
            ->line($this->message)
            ->action('Open Skillsman', rtrim((string) config('skillsman.frontend_url'), '/').$this->path);
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'message' => $this->message, 'path' => $this->path, 'refs' => $this->refs];
    }
}
