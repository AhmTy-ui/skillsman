<?php

namespace App\Services;

use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Models\ContactVerificationCode;
use App\Models\User;
use App\Notifications\ContactVerificationCodeNotification;
use Illuminate\Support\Facades\DB;

/**
 * One-time codes proving control of an email address or phone number. Codes are random,
 * single-use, short-lived and attempt-limited; only a keyed digest is stored.
 * Contact verification is NOT identity verification.
 */
class ContactVerificationService
{
    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_PHONE = 'phone';

    public function __construct(private readonly AuditLogger $audit) {}

    public function send(User $user, string $channel): void
    {
        $destination = $channel === self::CHANNEL_EMAIL ? $user->email : $user->phone_e164;

        if ($destination === null) {
            throw ApiException::unprocessable('channel_unavailable', 'No contact detail is registered for this channel.');
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($user, $channel, $code) {
            // Invalidate any previous outstanding code for this channel.
            ContactVerificationCode::where('user_id', $user->id)
                ->where('channel', $channel)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            ContactVerificationCode::forceCreate([
                'user_id' => $user->id,
                'channel' => $channel,
                'code_hash' => $this->digest($user, $channel, $code),
                'expires_at' => now()->addMinutes((int) config('skillsman.otp.ttl_minutes')),
            ]);
        });

        $user->notify(new ContactVerificationCodeNotification($code, $channel));
    }

    public function verify(User $user, string $channel, string $code): void
    {
        DB::transaction(function () use ($user, $channel, $code) {
            $record = ContactVerificationCode::where('user_id', $user->id)
                ->where('channel', $channel)
                ->whereNull('consumed_at')
                ->latest('created_at')
                ->lockForUpdate()
                ->first();

            $invalid = ApiException::unprocessable('invalid_code', 'The code is invalid or has expired. Request a new code.');

            if (! $record || $record->expires_at->isPast() || $record->attempts >= (int) config('skillsman.otp.max_attempts')) {
                throw $invalid;
            }

            if (! hash_equals($record->code_hash, $this->digest($user, $channel, $code))) {
                $record->increment('attempts');
                throw $invalid;
            }

            $record->forceFill(['consumed_at' => now()])->save();

            $column = $channel === self::CHANNEL_EMAIL ? 'email_verified_at' : 'phone_verified_at';
            $user->forceFill([$column => now()]);

            if ($user->status === UserStatus::PendingContactVerification) {
                $user->status = UserStatus::Active;
            }

            $user->save();
            $this->audit->record('contact.verified', $user, ['channel' => $channel], $user);
        });
    }

    private function digest(User $user, string $channel, string $code): string
    {
        return hash_hmac('sha256', "{$user->id}|{$channel}|{$code}", (string) config('app.key'));
    }
}
