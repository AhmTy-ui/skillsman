<?php

namespace App\Enums;

enum InvitationStatus: string
{
    case Sent = 'sent';
    case Viewed = 'viewed';
    case Interested = 'interested';
    case Declined = 'declined';
    case Expired = 'expired';
}
