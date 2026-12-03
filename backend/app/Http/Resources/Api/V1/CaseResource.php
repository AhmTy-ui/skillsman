<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Dispute;
use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Staff view of a support report or booking dispute. @mixin Report|Dispute */
class CaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->resource instanceof Dispute ? 'dispute' : 'report',
            'booking_id' => $this->booking_id,
            'reported_user_id' => $this->when($this->resource instanceof Report, fn () => $this->reported_user_id),
            'booking_status_before' => $this->when($this->resource instanceof Dispute, fn () => $this->booking_status_before?->value),
            'reason_code' => $this->reason_code,
            'description' => $this->description,
            'status' => $this->status->value,
            'assigned_to_me' => $this->assigned_to !== null && $this->assigned_to === $request->user()?->id,
            'is_assigned' => $this->assigned_to !== null,
            'resolution_code' => $this->resolution_code,
            'resolution_notes' => $this->resolution_notes,
            'resolved_at' => $this->resolved_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
