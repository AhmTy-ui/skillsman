<?php

namespace App\Actions\Bookings;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingEvent;
use App\Models\User;

class RecordBookingEvent
{
    public function record(Booking $booking, ?User $actor, string $type, ?BookingStatus $from = null, ?BookingStatus $to = null, array $details = []): BookingEvent
    {
        return BookingEvent::forceCreate([
            'booking_id' => $booking->id,
            'actor_user_id' => $actor?->id,
            'event_type' => $type,
            'from_status' => $from?->value,
            'to_status' => $to?->value,
            'details' => $details ?: null,
        ]);
    }
}
