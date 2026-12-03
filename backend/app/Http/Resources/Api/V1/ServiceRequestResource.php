<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\QuoteStatus;
use App\Models\ServiceRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A service request as seen by the current user. The exact address and access notes are only
 * shown to the customer and, once booked, the confirmed provider. Invited providers see only
 * their own quotes; the customer sees every sent quote.
 *
 * @mixin ServiceRequest
 */
class ServiceRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isOwner = $user && $this->isOwnedBy($user);
        $myProvider = $user?->providerProfile;
        $booking = $this->relationLoaded('booking') ? $this->booking : null;
        $isBookedProvider = $booking && $myProvider && $booking->provider_id === $myProvider->id;
        $canSeePrivate = $isOwner || $isBookedProvider;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->whenLoaded('category', fn () => new CategoryResource($this->category)),
            'lga' => $this->lga,
            'area_text' => $this->area_text,
            'exact_address' => $this->when($canSeePrivate, fn () => $this->exact_address_encrypted),
            'access_notes' => $this->when($canSeePrivate, fn () => $this->access_notes),
            'preferred_start_at' => $this->preferred_start_at?->toIso8601ZuluString(),
            'preferred_end_at' => $this->preferred_end_at?->toIso8601ZuluString(),
            'status' => $this->status->value,
            'is_owner' => $isOwner,
            'booking_id' => $booking?->id,
            'invitation' => $this->when(! $isOwner && $myProvider && $this->pivot, fn () => [
                'status' => $this->pivot->delivery_status,
                'sent_at' => $this->pivot->sent_at,
                'responded_at' => $this->pivot->responded_at,
            ]),
            'invited_providers' => $this->when($isOwner && $this->relationLoaded('invitedProviders'), fn () => $this->invitedProviders->map(fn ($p) => [
                'id' => $p->id,
                'public_name' => $p->public_name,
                'status' => $p->pivot->delivery_status,
            ])),
            'quotes' => $this->whenLoaded('quotes', fn () => QuoteResource::collection(
                $this->quotes
                    ->filter(fn ($q) => $isOwner ? $q->status !== QuoteStatus::Draft : ($myProvider && $q->provider_id === $myProvider->id))
                    ->sortByDesc('created_at')
                    ->values()
            )),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
