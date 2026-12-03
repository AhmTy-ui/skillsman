<?php

namespace App\Http\Resources\Api\V1;

/** Verifier/admin view: adds provider summary, assignment, checks and internal notes. */
class StaffVerificationSubmissionResource extends VerificationSubmissionResource
{
    protected bool $staffView = true;
}
