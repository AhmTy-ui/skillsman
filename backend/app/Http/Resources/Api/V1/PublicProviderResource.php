<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ProviderProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public provider card/profile. Contains no contact details, user IDs or verification evidence;
 * the badge describes only the check actually performed.
 *
 * @mixin ProviderProfile
 */
class PublicProviderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'public_name' => $this->public_name,
            'provider_type' => $this->provider_type,
            'description' => $this->description,
            'years_experience' => $this->years_experience,
            'verification' => [
                'status' => $this->verification_status->value,
                'label' => $this->verification_status->badgeLabel(),
                'explanation' => $this->verification_status->badgeExplanation(),
                'is_verified' => $this->verification_status->isVerifiedLevel(),
            ],
            'average_rating' => $this->average_rating !== null ? (float) $this->average_rating : null,
            'review_count' => $this->review_count,
            'services' => $this->whenLoaded('services', fn () => $this->services->where('is_active', true)->values()->map(fn ($s) => [
                'id' => $s->id,
                'category_id' => $s->category_id,
                'category_name' => $s->relationLoaded('category') ? $s->category?->name : null,
                'service_name' => $s->service_name,
                'description' => $s->description,
                'pricing_mode' => $s->pricing_mode->value,
            ])),
            'service_areas' => $this->whenLoaded('serviceAreas', fn () => $this->serviceAreas->map(fn ($a) => [
                'lga' => $a->lga,
                'town_or_area' => $a->town_or_area,
            ])),
        ];
    }
}
