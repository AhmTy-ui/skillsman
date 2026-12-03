<?php

namespace App\Actions\Reviews;

use App\Enums\ReviewStatus;
use App\Exceptions\ApiException;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Reviews require a completed booking; one review per party per booking. */
class SubmitReview
{
    public function execute(Booking $booking, User $reviewer, int $rating, ?string $comment): Review
    {
        if (! $booking->status->isReviewable()) {
            throw ApiException::conflict('booking_not_completed', 'You can review a booking once it is completed.');
        }

        $revieweeId = match (true) {
            $booking->isCustomer($reviewer) => $booking->provider->user_id,
            $booking->isProvider($reviewer) => $booking->customer_id,
            default => throw ApiException::forbidden('forbidden', 'Only booking parties can leave a review.'),
        };

        try {
            return DB::transaction(function () use ($booking, $reviewer, $revieweeId, $rating, $comment) {
                $review = Review::forceCreate([
                    'booking_id' => $booking->id,
                    'reviewer_id' => $reviewer->id,
                    'reviewee_user_id' => $revieweeId,
                    'rating' => $rating,
                    'comment' => $comment,
                    'status' => ReviewStatus::Published,
                ]);

                if ($booking->isCustomer($reviewer)) {
                    $this->refreshProviderRating($booking->provider);
                }

                return $review;
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiException::conflict('already_reviewed', 'You have already reviewed this booking.');
        }
    }

    public function refreshProviderRating(ProviderProfile $provider): void
    {
        $stats = Review::query()
            ->join('bookings', 'bookings.id', '=', 'reviews.booking_id')
            ->where('bookings.provider_id', $provider->id)
            ->whereColumn('reviews.reviewer_id', 'bookings.customer_id')
            ->where('reviews.status', ReviewStatus::Published->value)
            ->selectRaw('COUNT(*) as n, AVG(reviews.rating) as avg')
            ->first();

        $provider->forceFill([
            'review_count' => (int) $stats->n,
            'average_rating' => $stats->n ? round((float) $stats->avg, 2) : null,
        ])->save();
    }
}
