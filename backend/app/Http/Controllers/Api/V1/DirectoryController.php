<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ProviderVerificationStatus;
use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CategoryResource;
use App\Http\Resources\Api\V1\PublicProviderResource;
use App\Models\ProviderProfile;
use App\Models\Review;
use App\Models\ServiceCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Public catalog and provider discovery. */
class DirectoryController extends Controller
{
    public function categories(): AnonymousResourceCollection
    {
        return CategoryResource::collection(
            ServiceCategory::active()->orderBy('sort_order')->orderBy('name')->get()
        );
    }

    public function lgas(): JsonResponse
    {
        return response()->json(['data' => array_values(config('skillsman.launch_lgas'))]);
    }

    public function providers(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'category_id' => ['nullable', 'uuid'],
            'lga' => ['nullable', 'string', Rule::in(config('skillsman.launch_lgas'))],
            'q' => ['nullable', 'string', 'max:80'],
            'verified_only' => ['nullable', 'boolean'],
        ]);

        $verified = $this->verifiedStatuses();
        $onlyVerified = $request->boolean('verified_only') || ! config('skillsman.marketplace.allow_unverified_listing');

        $providers = ProviderProfile::query()
            ->publiclyVisible()
            ->serving($filters['category_id'] ?? null, $filters['lga'] ?? null)
            ->when($onlyVerified, fn ($q) => $q->whereIn('verification_status', $verified))
            ->when($filters['q'] ?? null, function ($q, string $term) {
                $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
                $q->where(fn ($w) => $w
                    ->whereRaw('LOWER(public_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$like])
                    ->orWhereHas('services', fn ($s) => $s->where('is_active', true)->whereRaw('LOWER(service_name) LIKE ?', [$like])));
            })
            ->with(['services.category', 'serviceAreas'])
            // Verified providers first, then by evidence of completed work.
            ->orderByRaw('CASE WHEN verification_status IN ('.implode(',', array_fill(0, count($verified), '?')).') THEN 0 ELSE 1 END', $verified)
            ->orderByDesc('review_count')
            ->orderByDesc('average_rating')
            ->orderBy('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return PublicProviderResource::collection($providers);
    }

    public function provider(ProviderProfile $provider): JsonResponse
    {
        $provider->load(['user', 'services.category', 'serviceAreas']);

        abort_unless($provider->isPubliclyVisible(), 404);

        $reviews = Review::query()
            ->join('bookings', 'bookings.id', '=', 'reviews.booking_id')
            ->where('bookings.provider_id', $provider->id)
            ->whereColumn('reviews.reviewer_id', 'bookings.customer_id')
            ->where('reviews.status', ReviewStatus::Published->value)
            ->latest('reviews.created_at')
            ->limit(10)
            ->get(['reviews.rating', 'reviews.comment', 'reviews.created_at']);

        return response()->json([
            'provider' => new PublicProviderResource($provider),
            'recent_reviews' => $reviews->map(fn ($r) => [
                'rating' => $r->rating,
                'comment' => $r->comment,
                'created_at' => $r->created_at?->toIso8601ZuluString(),
            ]),
        ]);
    }

    /** @return list<string> */
    private function verifiedStatuses(): array
    {
        return array_values(array_map(fn ($s) => $s->value, array_filter(
            ProviderVerificationStatus::cases(),
            fn ($s) => $s->isVerifiedLevel(),
        )));
    }
}
