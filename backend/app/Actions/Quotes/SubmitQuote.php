<?php

namespace App\Actions\Quotes;

use App\Enums\InvitationStatus;
use App\Enums\QuoteStatus;
use App\Enums\ServiceRequestStatus;
use App\Exceptions\ApiException;
use App\Models\ProviderProfile;
use App\Models\Quote;
use App\Models\ServiceRequest;
use App\Notifications\MarketplaceUpdateNotification;
use Illuminate\Support\Facades\DB;

/**
 * Creates a new quote version. Totals are always calculated here, never accepted from the client.
 * A new version supersedes the provider's previous open quote for the same request.
 */
class SubmitQuote
{
    /** @param array<string, mixed> $data validated quote fields */
    public function execute(ServiceRequest $request, ProviderProfile $provider, array $data): Quote
    {
        $quote = DB::transaction(function () use ($request, $provider, $data) {
            $request = ServiceRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! $request->status->acceptsQuotes()) {
                throw ApiException::conflict('request_not_open', 'This request is no longer accepting quotes.');
            }

            $invitation = $request->invitationFor($provider);
            if (! $invitation || in_array($invitation->delivery_status, [InvitationStatus::Declined->value, InvitationStatus::Expired->value], true)) {
                throw ApiException::forbidden('not_invited', 'You are not invited to quote on this request.');
            }

            $amounts = [
                'labour_amount_kobo' => (int) $data['labour_amount_kobo'],
                'materials_amount_kobo' => isset($data['materials_amount_kobo']) ? (int) $data['materials_amount_kobo'] : null,
                'transport_amount_kobo' => isset($data['transport_amount_kobo']) ? (int) $data['transport_amount_kobo'] : null,
                'inspection_amount_kobo' => isset($data['inspection_amount_kobo']) ? (int) $data['inspection_amount_kobo'] : null,
            ];
            $total = array_sum(array_map('intval', $amounts));

            if ($total <= 0) {
                throw ApiException::unprocessable('invalid_total', 'A quote must have a total greater than zero.');
            }

            $previous = Quote::where('request_id', $request->id)
                ->where('provider_id', $provider->id)
                ->lockForUpdate()
                ->orderByDesc('version')
                ->get();

            Quote::whereIn('id', $previous->where('status', QuoteStatus::Sent)->pluck('id'))
                ->update(['status' => QuoteStatus::Revised->value, 'updated_at' => now()]);

            $quote = Quote::forceCreate($amounts + [
                'request_id' => $request->id,
                'provider_id' => $provider->id,
                'version' => ($previous->max('version') ?? 0) + 1,
                'status' => QuoteStatus::Sent,
                'total_amount_kobo' => $total,
                'currency' => 'NGN',
                'scope' => $data['scope'],
                'exclusions' => $data['exclusions'] ?? null,
                'materials_estimated' => (bool) ($data['materials_estimated'] ?? false),
                'proposed_schedule' => $data['proposed_schedule'] ?? null,
                'valid_until' => $data['valid_until'],
            ]);

            $request->invitedProviders()->updateExistingPivot($provider->id, [
                'delivery_status' => InvitationStatus::Interested->value,
                'responded_at' => now(),
            ]);

            if ($request->status === ServiceRequestStatus::Open) {
                $request->forceFill(['status' => ServiceRequestStatus::Quoted])->save();
            }

            return $quote;
        });

        $request->customer->notify(new MarketplaceUpdateNotification(
            'quote.received',
            $provider->public_name.' sent a quote for "'.$request->title.'"',
            '/requests/'.$request->id,
            ['request_id' => $request->id, 'quote_id' => $quote->id],
        ));

        return $quote;
    }
}
