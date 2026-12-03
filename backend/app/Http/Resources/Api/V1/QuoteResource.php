<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Quote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Quote */
class QuoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'request_id' => $this->request_id,
            'provider' => $this->whenLoaded('provider', fn () => [
                'id' => $this->provider->id,
                'public_name' => $this->provider->public_name,
                'verification_label' => $this->provider->verification_status->badgeLabel(),
                'average_rating' => $this->provider->average_rating !== null ? (float) $this->provider->average_rating : null,
                'review_count' => $this->provider->review_count,
            ]),
            'version' => $this->version,
            'status' => $this->status->value,
            'currency' => $this->currency,
            'labour_amount_kobo' => $this->labour_amount_kobo,
            'materials_amount_kobo' => $this->materials_amount_kobo,
            'transport_amount_kobo' => $this->transport_amount_kobo,
            'inspection_amount_kobo' => $this->inspection_amount_kobo,
            'total_amount_kobo' => $this->total_amount_kobo,
            'materials_estimated' => $this->materials_estimated,
            'scope' => $this->scope,
            'exclusions' => $this->exclusions,
            'proposed_schedule' => $this->proposed_schedule,
            'valid_until' => $this->valid_until->toIso8601ZuluString(),
            'is_expired' => $this->isExpired(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
