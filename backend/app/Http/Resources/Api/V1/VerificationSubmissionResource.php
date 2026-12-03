<?php

namespace App\Http\Resources\Api\V1;

use App\Models\VerificationSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Verification submission. Internal reviewer notes and storage keys appear only in the staff view.
 *
 * @mixin VerificationSubmission
 */
class VerificationSubmissionResource extends JsonResource
{
    protected bool $staffView = false;

    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'status' => $this->status->value,
            'requested_level' => $this->requested_level->value,
            'granted_level' => $this->granted_level?->value,
            'reason_code' => $this->reason_code,
            'provider_message' => $this->provider_message,
            'submitted_at' => $this->submitted_at?->toIso8601ZuluString(),
            'reviewed_at' => $this->reviewed_at?->toIso8601ZuluString(),
            'expires_at' => $this->expires_at?->toIso8601ZuluString(),
            'documents' => $this->whenLoaded('documents', fn () => $this->documents->map(fn ($d) => [
                'id' => $d->id,
                'document_type' => $d->document_type,
                'original_filename' => $d->original_filename,
                'mime_type' => $d->mime_type,
                'size_bytes' => $d->size_bytes,
                'uploaded_at' => $d->uploaded_at?->toIso8601ZuluString(),
            ])),
        ];

        if ($this->staffView) {
            $data += [
                'provider' => $this->whenLoaded('provider', fn () => [
                    'id' => $this->provider->id,
                    'public_name' => $this->provider->public_name,
                    'provider_type' => $this->provider->provider_type,
                    'current_status' => $this->provider->verification_status->value,
                ]),
                'assigned_to_me' => $this->assigned_to !== null && $this->assigned_to === $request->user()?->id,
                'is_assigned' => $this->assigned_to !== null,
                'checks_performed' => $this->checks_performed,
                'reviewer_notes' => $this->reviewer_notes,
            ];
        }

        return $data;
    }
}
