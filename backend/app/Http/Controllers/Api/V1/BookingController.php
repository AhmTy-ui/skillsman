<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Bookings\ManageChangeRequest;
use App\Actions\Bookings\TransitionBooking;
use App\Actions\Reviews\SubmitReview;
use App\Enums\BookingStatus;
use App\Enums\ChangeRequestStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\TransitionBookingRequest;
use App\Http\Resources\Api\V1\BookingResource;
use App\Models\Booking;
use App\Models\BookingChangeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public const DETAIL_RELATIONS = ['serviceRequest', 'provider', 'customer.profile', 'changeRequests', 'events', 'dispute', 'reviews'];

    /** ?as=customer (default) or ?as=provider; ?state=active|past. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'as' => ['nullable', Rule::in(['customer', 'provider'])],
            'state' => ['nullable', Rule::in(['active', 'past'])],
        ]);
        $user = $request->user();
        $active = array_map(fn ($s) => $s->value, array_filter(BookingStatus::cases(), fn ($s) => $s->isActive() || $s === BookingStatus::Disputed));

        $query = ($filters['as'] ?? 'customer') === 'provider'
            ? Booking::where('provider_id', $user->providerProfile?->id ?? throw ApiException::forbidden('not_a_provider', 'Apply as a provider first.'))
            : Booking::where('customer_id', $user->id);

        $bookings = $query
            ->when(($filters['state'] ?? null) === 'active', fn ($q) => $q->whereIn('status', $active))
            ->when(($filters['state'] ?? null) === 'past', fn ($q) => $q->whereNotIn('status', $active))
            ->with(['serviceRequest', 'provider', 'customer.profile'])
            ->latest()
            ->paginate($this->perPage($request));

        return BookingResource::collection($bookings);
    }

    public function show(Request $request, Booking $booking): BookingResource
    {
        $this->authorize('view', $booking);

        return new BookingResource($booking->load(self::DETAIL_RELATIONS));
    }

    public function transition(TransitionBookingRequest $request, Booking $booking, TransitionBooking $transition): BookingResource
    {
        $this->authorize('participate', $booking);

        $actor = TransitionBooking::actorFor($booking, $request->user());
        $booking = $transition->execute($booking, $request->user(), $actor, BookingStatus::from($request->validated('to')), $request->validated());

        return new BookingResource($booking->fresh(self::DETAIL_RELATIONS));
    }

    public function proposeChange(Request $request, Booking $booking, ManageChangeRequest $changes): JsonResponse
    {
        $this->authorize('participate', $booking);

        if (! $booking->isProvider($request->user())) {
            throw ApiException::forbidden('forbidden', 'Only the provider can propose a change to the job.');
        }

        $data = $request->validate([
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'additional_amount_kobo' => ['required', 'integer', 'min:0', 'max:10000000000'],
        ]);

        $changes->propose($booking, $request->user(), $data['description'], (int) $data['additional_amount_kobo']);

        return (new BookingResource($booking->fresh(self::DETAIL_RELATIONS)))->response()->setStatusCode(201);
    }

    public function respondToChange(Request $request, BookingChangeRequest $changeRequest, ManageChangeRequest $changes): BookingResource
    {
        $booking = $changeRequest->booking;
        $this->authorize('view', $booking);

        $data = $request->validate([
            'decision' => ['required', Rule::in([ChangeRequestStatus::Approved->value, ChangeRequestStatus::Rejected->value, ChangeRequestStatus::Withdrawn->value])],
        ]);

        $changes->respond($changeRequest, $request->user(), ChangeRequestStatus::from($data['decision']));

        return new BookingResource($booking->fresh(self::DETAIL_RELATIONS));
    }

    public function review(Request $request, Booking $booking, SubmitReview $reviews): JsonResponse
    {
        $this->authorize('participate', $booking);

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $review = $reviews->execute($booking, $request->user(), (int) $data['rating'], $data['comment'] ?? null);

        return response()->json([
            'id' => $review->id,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'created_at' => $review->created_at?->toIso8601ZuluString(),
        ], 201);
    }
}
