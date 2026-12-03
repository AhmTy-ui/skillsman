<?php

namespace App\Enums;

enum UserStatus: string
{
    case Active = 'active';
    case PendingContactVerification = 'pending_contact_verification';
    case Suspended = 'suspended';
    case Closed = 'closed';

    public function canSignIn(): bool
    {
        return in_array($this, [self::Active, self::PendingContactVerification], true);
    }
}
