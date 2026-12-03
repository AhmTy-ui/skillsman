<?php

namespace App\Actions\Bookings;

use App\Enums\BookingStatus;
use App\Enums\CaseStatus;
use App\Enums\ChangeRequestStatus;
use App\Enums\ServiceRequestStatus;
use App\Exceptions\ApiException;
use App\Models\Booking;
use App\Models\Dispute;
use App\Models\User;
use App\Notifications\MarketplaceUpdateNotification;
use App\Services\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The only code path that changes booking status. Validates the transition and the actor
 * against BookingStatus::allowedTransitions() and records an append-only event.
 */
class TransitionBooking
{
    public function __construct(
        private readonly RecordBookingEvent $events,
        private readonly AuditLogger $audit,
    ) {}

    /** Resolve which side of the booking the user is on; staff never act through this. */
    public static function actorFor(Booking $booking, User $user): ?string
    {
        return match (true) {
            $booking->isCustomer($user) => BookingStatus::ACTOR_CUSTOMER,
            $booking->isProvider($user) => BookingStatus::ACTOR_PROVIDER,
            default => null,
        };
    }

    /**
     * @param  array{scheduled_for?: string, reason?: string, reason_code?: string, description?: string, note?: string}  $data
     */
    public function execute(Booking $booking, User $user, string $actor, BookingStatus $to, array $data = []): Booking
    {
        $booking = DB::transaction(function () use ($booking, $user, $actor, $to, $data) {
            /** @var Booking $booking */
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $from = $booking->status;

            if (! $from->canTransitionTo($to, $actor)) {
                throw ApiException::conflict('invalid_transition', "A booking cannot move from {$from->value} to {$to->value} by the {$actor}.");
            }

            $details = array_filter(['note' => $data['note'] ?? null]);

            switch ($to) {
                case BookingStatus::Scheduled:
                    if (empty($data['scheduled_for'])) {
                        throw ApiException::unprocessable('scheduled_for_required', 'Choose a date and time for the job.');
                    }
                    $booking->scheduled_for = Carbon::parse($data['scheduled_for']);
                    $details['scheduled_for'] = $booking->scheduled_for->toIso8601ZuluString();
                    break;

                case BookingStatus::CompletionPending:
                    if ($booking->changeRequests()->where('status', ChangeRequestStatus::Pending->value)->exists()) {
                        throw ApiException::conflict('change_request_pending', 'Resolve the pending change request before marking the job complete.');
                    }
                    break;

                case BookingStatus::Completed:
                    $booking->completed_at = now();
                    break;

                case BookingStatus::Cancelled:
                    if ($actor !== BookingStatus::ACTOR_STAFF && empty($data['reason'])) {
                        throw ApiException::unprocessable('reason_required', 'Give a reason for cancelling.');
                    }
                    $booking->cancelled_at = now();
                    $details['reason'] = $data['reason'] ?? null;
                    break;

                case BookingStatus::Disputed:
                    $dispute = $this->openDispute($booking, $user, $from, $data);
                    $details['dispute_id'] = $dispute->id;
                    break;

                default:
                    break;
            }

            $booking->status = $to;
            $booking->save();

            $booking->serviceRequest->forceFill(['status' => match ($to) {
                BookingStatus::Cancelled => ServiceRequestStatus::Cancelled,
                BookingStatus::Disputed => ServiceRequestStatus::Disputed,
                BookingStatus::Closed => ServiceRequestStatus::Closed,
                default => ServiceRequestStatus::Accepted,
            }])->save();

            $this->events->record($booking, $user, 'booking.status_changed', $from, $to, $details);
            $this->audit->record('booking.transition', $booking, ['from' => $from->value, 'to' => $to->value, 'actor' => $actor], $user);

            return $booking;
        });

        $this->notifyOtherParty($booking, $user, $to);

        return $booking;
    }

    private function openDispute(Booking $booking, User $user, BookingStatus $from, array $data): Dispute
    {
        if (empty($data['reason_code']) || empty($data['description'])) {
            throw ApiException::unprocessable('dispute_details_required', 'Describe the problem and choose a reason.');
        }

        $dispute = Dispute::where('booking_id', $booking->id)->lockForUpdate()->first() ?? new Dispute(['booking_id' => $booking->id]);

        if ($dispute->exists && ! $dispute->status->isClosed()) {
            throw ApiException::conflict('dispute_open', 'A dispute is already open for this booking.');
        }

        $dispute->forceFill([
            'booking_id' => $booking->id,
            'opened_by' => $user->id,
            'reason_code' => $data['reason_code'],
            'description' => $data['description'],
            'status' => CaseStatus::Open,
            'booking_status_before' => $from,
            'assigned_to' => null,
            'resolution_code' => null,
            'resolution_notes' => null,
            'resolved_at' => null,
        ])->save();

        return $dispute;
    }

    private function notifyOtherParty(Booking $booking, User $actor, BookingStatus $to): void
    {
        $booking->loadMissing(['customer', 'provider.user']);
        $label = str_replace('_', ' ', $to->value);

        if ($booking->customer_id !== $actor->id) {
            $booking->customer->notify(new MarketplaceUpdateNotification('booking.updated', "Booking update: {$label}", '/bookings/'.$booking->id, ['booking_id' => $booking->id]));
        }
        if ($booking->provider->user_id !== $actor->id) {
            $booking->provider->user->notify(new MarketplaceUpdateNotification('booking.updated', "Job update: {$label}", '/provider/jobs/'.$booking->id, ['booking_id' => $booking->id]));
        }
    }
}
