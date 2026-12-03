<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Initialized = 'initialized';
    case Pending = 'pending';
    case Successful = 'successful';
    case Failed = 'failed';
    case Reversed = 'reversed';
    case Refunded = 'refunded';
    case Disputed = 'disputed';
}
