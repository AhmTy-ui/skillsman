<?php

namespace App\Actions\Verification;

use App\Enums\ProviderVerificationStatus;
use App\Enums\SubmissionStatus;
use App\Enums\VerificationLevel;
use App\Exceptions\ApiException;
use App\Models\ProviderProfile;
use App\Models\User;
use App\Models\VerificationSubmission;
use App\Notifications\MarketplaceUpdateNotification;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Verification workflow: provider submits evidence, a verifier takes the case, records the
 * checks performed and the outcome. The provider badge reflects only checks actually done.
 */
class ManageVerification
{
    public const DECISION_APPROVE = 'approve';
    public const DECISION_REJECT = 'reject';
    public const DECISION_CORRECTIONS = 'request_corrections';

    public function __construct(private readonly AuditLogger $audit) {}

    public function submit(VerificationSubmission $submission, User $provider): VerificationSubmission
    {
        return DB::transaction(function () use ($submission, $provider) {
            $submission = VerificationSubmission::whereKey($submission->id)->lockForUpdate()->firstOrFail();

            if (! $submission->status->isEditableByProvider()) {
                throw ApiException::conflict('submission_locked', 'This submission has already been sent for review.');
            }
            if (! $submission->documents()->exists()) {
                throw ApiException::unprocessable('documents_required', 'Upload at least one document before submitting.');
            }

            $submission->forceFill(['status' => SubmissionStatus::Submitted, 'submitted_at' => now()])->save();
            $this->setPendingStatus($submission->provider, ProviderVerificationStatus::Submitted);
            $this->audit->record('verification.submitted', $submission, ['level' => $submission->requested_level->value], $provider);

            return $submission;
        });
    }

    public function assign(VerificationSubmission $submission, User $verifier): VerificationSubmission
    {
        return DB::transaction(function () use ($submission, $verifier) {
            $submission = VerificationSubmission::whereKey($submission->id)->lockForUpdate()->firstOrFail();

            if (! in_array($submission->status, [SubmissionStatus::Submitted, SubmissionStatus::InReview], true)) {
                throw ApiException::conflict('submission_not_reviewable', 'This submission is not awaiting review.');
            }
            if ($submission->assigned_to && $submission->assigned_to !== $verifier->id) {
                throw ApiException::conflict('already_assigned', 'This case is assigned to another verifier.');
            }

            $submission->forceFill(['status' => SubmissionStatus::InReview, 'assigned_to' => $verifier->id])->save();
            $this->setPendingStatus($submission->provider, ProviderVerificationStatus::InReview);
            $this->audit->record('verification.assigned', $submission, [], $verifier);

            return $submission;
        });
    }

    /**
     * @param  array{decision: string, granted_level?: ?string, checks_performed: list<string>, reason_code: string, reviewer_notes?: ?string, provider_message?: ?string, expires_at?: ?string}  $data
     */
    public function decide(VerificationSubmission $submission, User $verifier, array $data): VerificationSubmission
    {
        $submission = DB::transaction(function () use ($submission, $verifier, $data) {
            $submission = VerificationSubmission::whereKey($submission->id)->lockForUpdate()->firstOrFail();

            if ($submission->status !== SubmissionStatus::InReview || $submission->assigned_to !== $verifier->id) {
                throw ApiException::conflict('not_assigned', 'Take this case before recording a decision.');
            }

            $provider = $submission->provider;
            $fields = [
                'reviewed_by' => $verifier->id,
                'reviewed_at' => now(),
                'checks_performed' => $data['checks_performed'],
                'reason_code' => $data['reason_code'],
                'reviewer_notes' => $data['reviewer_notes'] ?? null,
                'provider_message' => $data['provider_message'] ?? null,
            ];

            switch ($data['decision']) {
                case self::DECISION_APPROVE:
                    $level = VerificationLevel::from($data['granted_level'] ?? $submission->requested_level->value);
                    $expires = isset($data['expires_at']) ? now()->parse($data['expires_at']) : now()->addYears(2);
                    $fields += ['status' => SubmissionStatus::Approved, 'granted_level' => $level, 'expires_at' => $expires];
                    $provider->forceFill(['verification_status' => $level->providerStatus(), 'verification_expires_at' => $expires])->save();
                    break;

                case self::DECISION_REJECT:
                    $fields['status'] = SubmissionStatus::Rejected;
                    $this->revertPendingStatus($provider, ProviderVerificationStatus::Rejected);
                    break;

                case self::DECISION_CORRECTIONS:
                    $fields['status'] = SubmissionStatus::CorrectionsRequested;
                    $this->revertPendingStatus($provider, ProviderVerificationStatus::Draft);
                    break;

                default:
                    throw ApiException::unprocessable('invalid_decision', 'Unknown decision.');
            }

            $submission->forceFill($fields)->save();
            $this->audit->record('verification.decided', $submission, [
                'decision' => $data['decision'],
                'granted_level' => $submission->granted_level?->value,
                'reason_code' => $data['reason_code'],
                'checks' => $data['checks_performed'],
            ], $verifier);

            return $submission;
        });

        $submission->provider->user->notify(new MarketplaceUpdateNotification(
            'verification.decided',
            'Your verification review has an update.',
            '/provider/verification',
            ['submission_id' => $submission->id],
        ));

        return $submission;
    }

    /** Keep an existing valid badge visible while a new submission is pending. */
    private function setPendingStatus(ProviderProfile $provider, ProviderVerificationStatus $status): void
    {
        if (! $provider->verification_status->isVerifiedLevel() && $provider->verification_status !== ProviderVerificationStatus::Suspended) {
            $provider->forceFill(['verification_status' => $status])->save();
        }
    }

    private function revertPendingStatus(ProviderProfile $provider, ProviderVerificationStatus $status): void
    {
        if (in_array($provider->verification_status, [ProviderVerificationStatus::Submitted, ProviderVerificationStatus::InReview], true)) {
            $provider->forceFill(['verification_status' => $status])->save();
        }
    }
}
