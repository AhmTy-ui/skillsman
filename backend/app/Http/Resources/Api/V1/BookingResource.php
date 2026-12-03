<?php

namespace App\Http\Resources\Api\V1;

use App\Actions\Bookings\TransitionBooking;
use App\Enums\BookingStatus;
use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Booking */
class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $actor = $user ? TransitionBooking::actorFor($this->resource, $user) : null;
        $detailed = $this->relationLoaded('serviceRequest');

        return [
            'id' => $this->id,
            'request_id' => $this->request_id,
            'status' => $this->status->value,
            'my_side' => $actor,
            'next_actor' => $this->status->nextActor(),
            // Statuses the current user may move this booking to; drives the UI's action buttons.
            'allowed_transitions' => $actor ? array_values(array_filter(
                array_keys($this->status->allowedTransitions()),
                fn (string $to) => $this->status->canTransitionTo(BookingStatus::from($to), $actor),
            )) : [],
            'scheduled_for' => $this->scheduled_for?->toIso8601ZuluString(),
            'currency' => $this->currency,
            'accepted_total_kobo' => $this->accepted_total_kobo,
            'current_total_kobo' => $this->when($this->relationLoaded('changeRequests'), fn () => $this->currentTotalKobo()),
            'accepted_scope' => $this->accepted_scope_snapshot,
            'provider' => $this->whenLoaded('provider', fn () => [
                'id' => $this->provider->id,
                'public_name' => $this->provider->public_name,
                'verification_label' => $this->provider->verification_status->badgeLabel(),
            ]),
            'customer' => $this->whenLoaded('customer', fn () => [
                'display_name' => $this->customer->profile?->display_name ?? $this->customer->name,
                // Contact details are shared only between the two booking parties.
                'phone' => $actor ? $this->customer->phone_e164 : null,
            ]),
            'job' => $this->when($detailed, fn () => [
                'title' => $this->serviceRequest->title,
                'description' => $this->serviceRequest->description,
                'lga' => $this->serviceRequest->lga,
                'area_text' => $this->serviceRequest->area_text,
                'exact_address' => $actor ? $this->serviceRequest->exact_address_encrypted : null,
                'access_notes' => $actor ? $this->serviceRequest->access_notes : null,
            ]),
            'change_requests' => $this->whenLoaded('changeRequests', fn () => $this->changeRequests->map(fn ($c) => [
                'id' => $c->id,
                'description' => $c->description,
                'additional_amount_kobo' => $c->additional_amount_kobo,
                'status' => $c->status->value,
                'requested_by_me' => $user && $c->requested_by === $user->id,
                'responded_at' => $c->responded_at?->toIso8601ZuluString(),
                'created_at' => $c->created_at?->toIso8601ZuluString(),
            ])),
            'events' => $this->whenLoaded('events', fn () => $this->events->map(fn ($e) => [
                'type' => $e->event_type,
                'from_status' => $e->from_status,
                'to_status' => $e->to_status,
                'by_me' => $user && $e->actor_user_id === $user->id,
                'details' => array_intersect_key($e->details ?? [], array_flip(['scheduled_for', 'reason', 'note', 'additional_amount_kobo'])),
                'created_at' => $e->created_at?->toIso8601ZuluString(),
            ])),
            'dispute' => $this->whenLoaded('dispute', fn () => $this->dispute ? [
                'id' => $this->dispute->id,
                'status' => $this->dispute->status->value,
                'reason_code' => $this->dispute->reason_code,
            ] : null),
            'my_review_submitted' => $this->when($this->relationLoaded('reviews') && $user, fn () => $this->reviews->contains('reviewer_id', $user->id)),
            'completed_at' => $this->completed_at?->toIso8601ZuluString(),
            'cancelled_at' => $this->cancelled_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
