<?php

namespace App\Support;

/** Canonical forms used for storage, uniqueness and login lookup. */
final class ContactNormalizer
{
    public static function email(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' ? null : $email;
    }

    /** Nigerian local numbers (0803…) become E.164 (+234803…); other input is kept if already E.164. */
    public static function phone(?string $phone): ?string
    {
        $raw = trim((string) $phone);
        if ($raw === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $raw);

        return match (true) {
            str_starts_with($raw, '+') => '+'.$digits,
            str_starts_with($digits, '234') => '+'.$digits,
            strlen($digits) === 11 && str_starts_with($digits, '0') => '+234'.substr($digits, 1),
            default => '+'.$digits,
        };
    }

    public static function isValidPhone(string $e164): bool
    {
        return (bool) preg_match('/^\+[1-9]\d{7,14}$/', $e164);
    }
}
