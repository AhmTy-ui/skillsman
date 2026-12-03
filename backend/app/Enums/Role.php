<?php

namespace App\Enums;

enum Role: string
{
    case Customer = 'customer';
    case Provider = 'provider';
    case Support = 'support';
    case Verifier = 'verifier';
    case Admin = 'admin';

    /** Staff roles are never self-selected and require MFA. */
    public function isStaff(): bool
    {
        return in_array($this, [self::Support, self::Verifier, self::Admin], true);
    }

    /** @return list<self> */
    public static function staff(): array
    {
        return [self::Support, self::Verifier, self::Admin];
    }
}
