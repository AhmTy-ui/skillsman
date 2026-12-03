<?php

namespace App\Enums;

enum ServiceRequestStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case Quoted = 'quoted';
    case Accepted = 'accepted';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Disputed = 'disputed';
    case Closed = 'closed';

    public function acceptsQuotes(): bool
    {
        return in_array($this, [self::Open, self::Quoted], true);
    }
}
