<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Placeholder SMS channel until an SMS provider is selected. The 'log' driver is for local
 * development only, because it writes message text (which may contain a code) to the log.
 */
class SmsChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        $to = $notifiable->routeNotificationFor('sms', $notification);

        if (! $to || ! method_exists($notification, 'toSms')) {
            return;
        }

        $message = $notification->toSms($notifiable);
        $driver = config('skillsman.sms.driver');

        if ($driver === 'null') {
            return;
        }

        if ($driver === 'log') {
            if (! app()->environment(['local', 'testing'])) {
                throw new RuntimeException('The log SMS driver is not permitted outside local development.');
            }

            Log::channel('single')->info('[dev sms] to '.substr($to, 0, 6).'****', ['message' => $message]);

            return;
        }

        throw new RuntimeException("SMS driver [{$driver}] is not configured.");
    }
}
