<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Requests\CreateServiceRequest;
use App\Enums\InvitationStatus;
use App\Enums\QuoteStatus;
use App\Enums\ServiceRequestStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreServiceRequestRequest;
use App\Http\Resources\Api\V1\ServiceRequestResource;
use App\Models\Quote;
use App\Models\ServiceRequest;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ServiceRequestController extends Controller
{
    private const DETAIL_RELATIONS = ['category', 'quotes.provider', 'booking', 'invitedProviders'];

    /** The customer's own requests. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $requests = ServiceRequest::query()
            ->where('customer_id', $request->user()->id)
            ->with(['category', 'booking'])
            ->latest()
            ->paginate($this->perPage($request));

        return ServiceRequestResource::collection($requests);
    }

    public function store(StoreServiceRequestRequest $request, CreateServiceRequest $create): JsonResponse
    {
        $this->authorize('create', ServiceRequest::class);

        $serviceRequest = $create->execute(
            $request->user(),
            $request->requestData(),
            $request->validated('provider_ids') ?? [],
        );

        return (new ServiceRequestResource($serviceRequest->load(self::DETAIL_RELATIONS)))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, ServiceRequest $serviceRequest): ServiceRequestResource
    {
        $this->authorize('view', $serviceRequest);

        $provider = $request->user()->providerProfile;
        if ($provider && ! $serviceRequest->isOwnedBy($request->user())) {
            $invitation = $serviceRequest->invitationFor($provider);

            if ($invitation->delivery_status === InvitationStatus::Sent->value) {
                $serviceRequest->invitedProviders()->updateExistingPivot($provider->id, ['delivery_status' => InvitationStatus::Viewed->value]);
                $invitation->delivery_status = InvitationStatus::Viewed->value;
            }

            $serviceRequest->setRelation('pivot', $invitation);
        }

        return new ServiceRequestResource($serviceRequest->load(self::DETAIL_RELATIONS));
    }

    public function cancel(Request $request, ServiceRequest $serviceRequest, AuditLogger $audit): ServiceRequestResource
    {
        $this->authorize('cancel', $serviceRequest);

        DB::transaction(function () use ($serviceRequest, $request, $audit) {
            $locked = ServiceRequest::whereKey($serviceRequest->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->acceptsQuotes()) {
                throw ApiException::conflict('request_not_open', 'Only open requests can be cancelled. To cancel a booking, use the booking page.');
            }

            $locked->forceFill(['status' => ServiceRequestStatus::Cancelled])->save();
            Quote::where('request_id', $locked->id)
                ->where('status', QuoteStatus::Sent->value)
                ->update(['status' => QuoteStatus::Rejected->value, 'updated_at' => now()]);

            $audit->record('request.cancelled', $locked, [], $request->user());
        });

        return new ServiceRequestResource($serviceRequest->fresh(self::DETAIL_RELATIONS));
    }

    /** Provider inbox: requests the provider was invited to. */
    public function inbox(Request $request): AnonymousResourceCollection
    {
        $provider = $request->user()->providerProfile ?? throw ApiException::forbidden('not_a_provider', 'Apply as a provider first.');
        $filter = $request->validate(['filter' => ['nullable', Rule::in(['open', 'all'])]])['filter'] ?? 'open';

        $requests = $provider->invitedRequests()
            ->when($filter === 'open', fn ($q) => $q
                ->whereIn('service_requests.status', [ServiceRequestStatus::Open->value, ServiceRequestStatus::Quoted->value])
                ->whereNotIn('service_request_providers.delivery_status', [InvitationStatus::Declined->value, InvitationStatus::Expired->value]))
            ->with('category')
            ->orderByDesc('service_request_providers.sent_at')
            ->paginate($this->perPage($request));

        return ServiceRequestResource::collection($requests);
    }

    public function decline(Request $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $this->authorize('quote', $serviceRequest);
        $data = $request->validate(['reason' => ['required', Rule::in(['not_available', 'outside_area', 'not_my_trade', 'job_too_small', 'job_too_large', 'other'])]]);
        $provider = $request->user()->providerProfile;

        if (Quote::where('request_id', $serviceRequest->id)->where('provider_id', $provider->id)->where('status', QuoteStatus::Sent->value)->exists()) {
            throw ApiException::conflict('quote_open', 'Withdraw your quote before declining this request.');
        }

        $serviceRequest->invitedProviders()->updateExistingPivot($provider->id, [
            'delivery_status' => InvitationStatus::Declined->value,
            'decline_reason' => $data['reason'],
            'responded_at' => now(),
        ]);

        return response()->json(['status' => InvitationStatus::Declined->value]);
    }
}
