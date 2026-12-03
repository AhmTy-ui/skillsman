<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Quotes\AcceptQuote;
use App\Actions\Quotes\SubmitQuote;
use App\Enums\QuoteStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreQuoteRequest;
use App\Http\Resources\Api\V1\BookingResource;
use App\Http\Resources\Api\V1\QuoteResource;
use App\Models\Quote;
use App\Models\ServiceRequest;
use App\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class QuoteController extends Controller
{
    /** Submits a new quote version (a revision supersedes the provider's previous quote). */
    public function store(StoreQuoteRequest $request, ServiceRequest $serviceRequest, SubmitQuote $submit): JsonResponse
    {
        $this->authorize('quote', $serviceRequest);

        $quote = $submit->execute($serviceRequest, $request->user()->providerProfile, $request->validated());

        return (new QuoteResource($quote->load('provider')))->response()->setStatusCode(201);
    }

    public function withdraw(Request $request, Quote $quote): QuoteResource
    {
        $this->authorize('withdraw', $quote);

        $quote = DB::transaction(function () use ($quote) {
            $quote = Quote::whereKey($quote->id)->lockForUpdate()->firstOrFail();

            if ($quote->status !== QuoteStatus::Sent) {
                throw ApiException::conflict('quote_not_current', 'Only a current quote can be withdrawn.');
            }

            $quote->forceFill(['status' => QuoteStatus::Withdrawn])->save();

            return $quote;
        });

        return new QuoteResource($quote->load('provider'));
    }

    /**
     * Requires an Idempotency-Key header: a retried request (e.g. after a dropped connection)
     * returns the original booking instead of failing or creating a second one.
     */
    public function accept(Request $request, Quote $quote, AcceptQuote $accept, IdempotencyService $idempotency): JsonResponse
    {
        $this->authorize('accept', $quote);

        return $idempotency->run($request, $request->user(), 'quote.accept', function () use ($quote, $request, $accept) {
            $booking = $accept->execute($quote, $request->user());

            return (new BookingResource($booking->load(['serviceRequest', 'provider', 'customer.profile', 'changeRequests'])))
                ->response()
                ->setStatusCode(201);
        });
    }
}
