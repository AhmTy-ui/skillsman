<?php

namespace App\Enums;

/** Shared lifecycle for support reports and booking disputes. */
enum CaseStatus: string
{
    case Open = 'open';
    case Assigned = 'assigned';
    case Resolved = 'resolved';
    case Dismissed = 'dismissed';

    public function isClosed(): bool
    {
        return in_array($this, [self::Resolved, self::Dismissed], true);
    }
}
