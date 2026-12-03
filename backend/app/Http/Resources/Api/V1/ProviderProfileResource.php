<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ProviderProfile;
use Illuminate\Http\Request;

/** The provider's own view of their profile, including unpublished settings. @mixin ProviderProfile */
class ProviderProfileResource extends PublicProviderResource
{
    public function toArray(Request $request): array
    {
        // array_merge so the owner versions of services/service_areas replace the public ones.
        return array_merge(parent::toArray($request), [
            'is_published' => $this->is_published,
            'verification_expires_at' => $this->verification_expires_at?->toIso8601ZuluString(),
            'services' => $this->whenLoaded('services', fn () => $this->services->map(fn ($s) => [
                'id' => $s->id,
                'category_id' => $s->category_id,
                'service_name' => $s->service_name,
                'description' => $s->description,
                'pricing_mode' => $s->pricing_mode->value,
                'is_active' => $s->is_active,
            ])),
            'service_areas' => $this->whenLoaded('serviceAreas', fn () => $this->serviceAreas->map(fn ($a) => [
                'id' => $a->id,
                'lga' => $a->lga,
                'town_or_area' => $a->town_or_area,
                'travel_radius_km' => $a->travel_radius_km !== null ? (float) $a->travel_radius_km : null,
            ])),
            'availability' => $this->whenLoaded('availability', fn () => $this->availability->map(fn ($a) => [
                'weekday' => $a->weekday,
                'start_time' => substr((string) $a->start_time, 0, 5),
                'end_time' => substr((string) $a->end_time, 0, 5),
                'is_available' => $a->is_available,
            ])),
        ]);
    }
}
