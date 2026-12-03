<?php

namespace App\Actions\Quotes;

use App\Actions\Bookings\RecordBookingEvent;
use App\Enums\BookingStatus;
use App\Enums\QuoteStatus;
use App\Enums\ServiceRequestStatus;
use App\Exceptions\ApiException;
use App\Models\Booking;
use App\Models\Quote;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\MarketplaceUpdateNotification;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Customer acceptance: atomically creates the booking and snapshots the agreed scope and price.
 * Row locks plus the unique bookings.request_id constraint make concurrent acceptance safe.
 */
class AcceptQuote
{
    public function __construct(
        private readonly RecordBookingEvent $events,
        private readonly AuditLogger $audit,
    ) {}

    public function execute(Quote $quote, User $customer): Booking
    {
        try {
            $booking = DB::transaction(function () use ($quote, $customer) {
                $request = ServiceRequest::whereKey($quote->request_id)->lockForUpdate()->firstOrFail();
                $quote = Quote::whereKey($quote->id)->lockForUpdate()->firstOrFail();

                if (! $request->isOwnedBy($customer)) {
                    throw ApiException::forbidden('forbidden', 'Only the request owner can accept a quote.');
                }

                if (! $request->status->acceptsQuotes() || $request->booking()->exists()) {
                    throw ApiException::conflict('request_not_open', 'A quote has already been accepted for this request.');
                }

                if ($quote->status !== QuoteStatus::Sent) {
                    throw ApiException::conflict('quote_not_current', 'This quote has been revised, withdrawn or closed. Review the latest quote.');
                }

                if ($quote->isExpired()) {
                    $quote->forceFill(['status' => QuoteStatus::Expired])->save();
                    throw ApiException::conflict('quote_expired', 'This quote has expired. Ask the provider for a new quote.');
                }

                $booking = Booking::forceCreate([
                    'request_id' => $request->id,
                    'customer_id' => $customer->id,
                    'provider_id' => $quote->provider_id,
                    'accepted_quote_id' => $quote->id,
                    'status' => BookingStatus::Accepted,
                    'accepted_total_kobo' => $quote->total_amount_kobo,
                    'currency' => $quote->currency,
                    'accepted_scope_snapshot' => $quote->snapshot(),
                ]);

                $quote->forceFill(['status' => QuoteStatus::Accepted])->save();

                Quote::where('request_id', $request->id)
                    ->where('id', '!=', $quote->id)
                    ->whereIn('status', [QuoteStatus::Sent->value, QuoteStatus::Revised->value, QuoteStatus::Draft->value])
                    ->update(['status' => QuoteStatus::Rejected->value, 'updated_at' => now()]);

                $request->forceFill(['status' => ServiceRequestStatus::Accepted])->save();

                $this->events->record($booking, $customer, 'booking.created', null, BookingStatus::Accepted, [
                    'quote_id' => $quote->id,
                    'quote_version' => $quote->version,
                    'total_amount_kobo' => $quote->total_amount_kobo,
                ]);
                $this->audit->record('quote.accepted', $quote, ['booking_id' => $booking->id], $customer);

                return $booking;
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiException::conflict('request_not_open', 'A quote has already been accepted for this request.');
        }

        $booking->load('provider.user');
        $booking->provider->user->notify(new MarketplaceUpdateNotification(
            'booking.created',
            'Your quote was accepted. A booking has been created.',
            '/provider/jobs/'.$booking->id,
            ['booking_id' => $booking->id],
        ));

        return $booking;
    }
}
