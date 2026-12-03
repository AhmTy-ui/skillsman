<?php

namespace App\Enums;

enum SubmissionStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case InReview = 'in_review';
    case CorrectionsRequested = 'corrections_requested';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function isEditableByProvider(): bool
    {
        return in_array($this, [self::Draft, self::CorrectionsRequested], true);
    }
}
