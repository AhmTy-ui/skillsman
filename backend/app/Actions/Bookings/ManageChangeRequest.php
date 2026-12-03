<?php

namespace App\Actions\Bookings;

use App\Enums\BookingStatus;
use App\Enums\ChangeRequestStatus;
use App\Exceptions\ApiException;
use App\Models\Booking;
use App\Models\BookingChangeRequest;
use App\Models\User;
use App\Notifications\MarketplaceUpdateNotification;
use Illuminate\Support\Facades\DB;

/**
 * Scope/price changes after acceptance. The provider proposes; only the customer can approve.
 * The accepted quote snapshot is never edited: approved changes are separate records.
 */
class ManageChangeRequest
{
    public function __construct(private readonly RecordBookingEvent $events) {}

    public function propose(Booking $booking, User $provider, string $description, int $additionalKobo): BookingChangeRequest
    {
        $change = DB::transaction(function () use ($booking, $provider, $description, $additionalKobo) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! in_array($booking->status, [BookingStatus::Accepted, BookingStatus::Scheduled, BookingStatus::InProgress], true)) {
                throw ApiException::conflict('booking_not_active', 'Changes can only be proposed for an active job.');
            }

            if ($booking->changeRequests()->where('status', ChangeRequestStatus::Pending->value)->exists()) {
                throw ApiException::conflict('change_request_pending', 'Wait for the customer to respond to the pending change request.');
            }

            $change = BookingChangeRequest::forceCreate([
                'booking_id' => $booking->id,
                'requested_by' => $provider->id,
                'description' => $description,
                'additional_amount_kobo' => $additionalKobo,
                'status' => ChangeRequestStatus::Pending,
            ]);

            $this->events->record($booking, $provider, 'change_request.proposed', details: [
                'change_request_id' => $change->id,
                'additional_amount_kobo' => $additionalKobo,
            ]);

            return $change;
        });

        $booking->customer->notify(new MarketplaceUpdateNotification(
            'change_request.proposed',
            'Your provider requested a change to the job. Your approval is needed.',
            '/bookings/'.$booking->id,
            ['booking_id' => $booking->id],
        ));

        return $change;
    }

    public function respond(BookingChangeRequest $change, User $actor, ChangeRequestStatus $decision): BookingChangeRequest
    {
        return DB::transaction(function () use ($change, $actor, $decision) {
            $change = BookingChangeRequest::whereKey($change->id)->lockForUpdate()->firstOrFail();
            $booking = $change->booking;

            if ($change->status !== ChangeRequestStatus::Pending) {
                throw ApiException::conflict('change_request_closed', 'This change request has already been answered.');
            }

            $allowed = match ($decision) {
                ChangeRequestStatus::Approved, ChangeRequestStatus::Rejected => $booking->isCustomer($actor),
                ChangeRequestStatus::Withdrawn => $change->requested_by === $actor->id,
                default => false,
            };

            if (! $allowed) {
                throw ApiException::forbidden('forbidden', 'You cannot respond to this change request.');
            }

            $change->forceFill([
                'status' => $decision,
                'responded_by' => $actor->id,
                'responded_at' => now(),
            ])->save();

            $this->events->record($booking, $actor, 'change_request.'.$decision->value, details: [
                'change_request_id' => $change->id,
                'additional_amount_kobo' => $change->additional_amount_kobo,
            ]);

            return $change;
        });
    }
}
