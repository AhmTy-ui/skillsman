<?php

namespace App\Http\Requests\Api\V1;

use App\Actions\Verification\ManageVerification;
use App\Enums\VerificationLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VerificationDecisionRequest extends FormRequest
{
    public const CHECKS = ['identity_document', 'face_match', 'trade_certificate', 'licence', 'work_samples', 'reference_contacted', 'address'];

    public const REASON_CODES = ['checks_passed', 'document_unreadable', 'document_mismatch', 'document_expired', 'insufficient_evidence', 'suspected_fraud', 'other'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in([ManageVerification::DECISION_APPROVE, ManageVerification::DECISION_REJECT, ManageVerification::DECISION_CORRECTIONS])],
            'granted_level' => ['nullable', 'required_if:decision,'.ManageVerification::DECISION_APPROVE, Rule::enum(VerificationLevel::class)],
            'checks_performed' => ['required', 'array', 'min:1'],
            'checks_performed.*' => ['string', 'distinct', Rule::in(self::CHECKS)],
            'reason_code' => ['required', Rule::in(self::REASON_CODES)],
            'reviewer_notes' => ['nullable', 'string', 'max:3000'],
            'provider_message' => ['nullable', 'string', 'max:1000'],
            'expires_at' => ['nullable', 'date', 'after:today', 'before:+5 years'],
        ];
    }
}
