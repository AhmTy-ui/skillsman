<?php

namespace App\Policies;

use App\Enums\Role;
use App\Enums\SubmissionStatus;
use App\Models\User;
use App\Models\VerificationSubmission;

class VerificationSubmissionPolicy
{
    /** The provider who owns the submission. */
    public function manage(User $user, VerificationSubmission $submission): bool
    {
        return $submission->provider->user_id === $user->id;
    }

    /**
     * Verifiers see unassigned queue items and their own cases. Admins have emergency access,
     * which the controller audits. Nobody reviews their own provider evidence.
     */
    public function review(User $user, VerificationSubmission $submission): bool
    {
        if ($submission->provider->user_id === $user->id) {
            return false;
        }

        if ($user->hasRole(Role::Admin)) {
            return true;
        }

        if (! $user->hasRole(Role::Verifier)) {
            return false;
        }

        return $submission->assigned_to === $user->id
            || ($submission->assigned_to === null && $submission->status === SubmissionStatus::Submitted);
    }
}
