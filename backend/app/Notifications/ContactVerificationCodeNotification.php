<?php

namespace App\Notifications;

use App\Notifications\Channels\SmsChannel;
use App\Services\ContactVerificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ContactVerificationCodeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $code, public readonly string $channel)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return [$this->channel === ContactVerificationService::CHANNEL_EMAIL ? 'mail' : SmsChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Skillsman verification code')
            ->line("Your verification code is {$this->code}.")
            ->line('It expires in '.config('skillsman.otp.ttl_minutes').' minutes.')
            ->line('Skillsman staff will never ask you for this code.');
    }

    public function toSms(object $notifiable): string
    {
        return "Skillsman code: {$this->code}. Expires in ".config('skillsman.otp.ttl_minutes').' min. Never share it.';
    }
}
