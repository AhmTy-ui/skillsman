<?php

namespace Tests\Feature\Api;

use App\Enums\PricingMode;
use App\Enums\ProviderVerificationStatus;
use App\Enums\Role;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** End-to-end: request → quote → accept → job lifecycle → review, plus access control. */
class MarketplaceFlowTest extends TestCase
{
    use RefreshDatabase;

    private ServiceCategory $category;

    private User $customer;

    private User $providerUser;

    private ProviderProfile $provider;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->category = ServiceCategory::factory()->create(['name' => 'Plumbing', 'slug' => 'plumbing']);
        $this->customer = User::factory()->create();
        [$this->providerUser, $this->provider] = $this->makeProvider();
    }

    public function test_full_booking_loop(): void
    {
        $requestId = $this->createRequest([$this->provider->id]);

        // Invited provider sees the request but not the exact address.
        $this->actingAs($this->providerUser)->getJson("/api/v1/service-requests/{$requestId}")
            ->assertOk()
            ->assertJsonMissingPath('exact_address')
            ->assertJsonPath('invitation.status', 'viewed');

        // A client-supplied total is ignored; the server computes it.
        $quoteId = $this->actingAs($this->providerUser)->postJson("/api/v1/service-requests/{$requestId}/quotes", [
            'labour_amount_kobo' => 1_500_000,
            'materials_amount_kobo' => 500_000,
            'total_amount_kobo' => 1,
            'scope' => 'Replace the leaking kitchen pipe and test pressure.',
            'valid_until' => now()->addDays(7)->toIso8601String(),
        ])->assertCreated()->assertJsonPath('total_amount_kobo', 2_000_000)->json('id');

        $accept = fn (string $key) => $this->actingAs($this->customer)
            ->postJson("/api/v1/quotes/{$quoteId}/accept", [], ['Idempotency-Key' => $key]);

        $bookingId = $accept('accept-key-0001')
            ->assertCreated()
            ->assertJsonPath('status', 'accepted')
            ->assertJsonPath('accepted_total_kobo', 2_000_000)
            ->json('id');

        // A retried request with the same key replays the original booking.
        $accept('accept-key-0001')->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('id', $bookingId);
        // A new attempt cannot create a second booking.
        $accept('accept-key-0002')->assertStatus(409)->assertJsonPath('code', 'request_not_open');
        $this->assertSame(1, Booking::count());

        // Provider can now see the exact address.
        $this->actingAs($this->providerUser)->getJson("/api/v1/bookings/{$bookingId}")
            ->assertOk()
            ->assertJsonPath('job.exact_address', '12 Ogoja Road')
            ->assertJsonPath('allowed_transitions', ['scheduled', 'in_progress', 'cancelled', 'disputed']);

        $move = fn (User $as, string $to, array $extra = []) => $this->actingAs($as)
            ->postJson("/api/v1/bookings/{$bookingId}/transitions", ['to' => $to] + $extra);

        // The customer cannot start the job; the state machine rejects it with 409.
        $move($this->customer, 'in_progress')->assertStatus(409)->assertJsonPath('code', 'invalid_transition');

        $move($this->providerUser, 'scheduled', ['scheduled_for' => now()->addDay()->toIso8601String()])->assertOk();
        $move($this->providerUser, 'in_progress')->assertOk();

        // Scope change: provider proposes, customer approves, total updates.
        $changeId = $this->actingAs($this->providerUser)->postJson("/api/v1/bookings/{$bookingId}/change-requests", [
            'description' => 'Second pipe under the sink also needs replacing.',
            'additional_amount_kobo' => 300_000,
        ])->assertCreated()->json('change_requests.0.id');

        $move($this->providerUser, 'completion_pending')->assertStatus(409)->assertJsonPath('code', 'change_request_pending');

        $this->actingAs($this->customer)->postJson("/api/v1/change-requests/{$changeId}/respond", ['decision' => 'approved'])
            ->assertOk()
            ->assertJsonPath('current_total_kobo', 2_300_000);

        $move($this->providerUser, 'completion_pending')->assertOk();
        $move($this->customer, 'completed')->assertOk()->assertJsonPath('status', 'completed');

        $this->actingAs($this->customer)->postJson("/api/v1/bookings/{$bookingId}/reviews", ['rating' => 5, 'comment' => 'Quick and tidy.'])
            ->assertCreated();
        $this->actingAs($this->customer)->postJson("/api/v1/bookings/{$bookingId}/reviews", ['rating' => 1])
            ->assertStatus(409)
            ->assertJsonPath('code', 'already_reviewed');

        $this->getJson("/api/v1/providers/{$this->provider->id}")
            ->assertOk()
            ->assertJsonPath('provider.review_count', 1)
            ->assertJsonPath('recent_reviews.0.rating', 5);
    }

    public function test_records_are_hidden_from_unrelated_users(): void
    {
        $requestId = $this->createRequest([$this->provider->id]);
        $stranger = User::factory()->create();
        [$otherProviderUser] = $this->makeProvider();

        $this->actingAs($stranger)->getJson("/api/v1/service-requests/{$requestId}")->assertNotFound();
        $this->actingAs($otherProviderUser)->getJson("/api/v1/service-requests/{$requestId}")->assertNotFound();
        $this->actingAs($otherProviderUser)->postJson("/api/v1/service-requests/{$requestId}/quotes", [
            'labour_amount_kobo' => 100_000,
            'scope' => 'I would like to quote for this job too.',
            'valid_until' => now()->addDays(3)->toIso8601String(),
        ])->assertForbidden();

        $this->getJson('/api/v1/service-requests/not-a-uuid')->assertNotFound();
    }

    public function test_unverified_contact_cannot_create_requests(): void
    {
        $unverified = User::factory()->unverified()->create();

        $this->actingAs($unverified)->postJson('/api/v1/service-requests', $this->requestPayload([$this->provider->id]))
            ->assertForbidden();
    }

    public function test_search_lists_only_public_providers_with_badge_explanation(): void
    {
        $hidden = ProviderProfile::factory()->create(['is_published' => false]);

        $response = $this->getJson('/api/v1/providers?lga=Abakaliki&category_id='.$this->category->id)->assertOk();

        $ids = collect($response->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($this->provider->id));
        $this->assertFalse($ids->contains($hidden->id));
        $response->assertJsonPath('data.0.verification.label', 'Identity checked')
            ->assertJsonMissingPath('data.0.user_id');
    }

    private function createRequest(array $providerIds): string
    {
        return $this->actingAs($this->customer)
            ->postJson('/api/v1/service-requests', $this->requestPayload($providerIds))
            ->assertCreated()
            ->assertJsonPath('exact_address', '12 Ogoja Road')
            ->json('id');
    }

    private function requestPayload(array $providerIds): array
    {
        return [
            'category_id' => $this->category->id,
            'title' => 'Leaking kitchen pipe',
            'description' => 'Water is leaking under the kitchen sink since yesterday.',
            'lga' => 'Abakaliki',
            'area_text' => 'Near Presidential Hotel',
            'exact_address' => '12 Ogoja Road',
            'provider_ids' => $providerIds,
        ];
    }

    /** @return array{User, ProviderProfile} */
    private function makeProvider(): array
    {
        $user = User::factory()->withRole(Role::Provider)->create();
        $profile = ProviderProfile::factory()->for($user)->create([
            'verification_status' => ProviderVerificationStatus::IdentityChecked,
        ]);
        $profile->services()->create([
            'category_id' => $this->category->id,
            'service_name' => 'Pipe repairs',
            'pricing_mode' => PricingMode::Quote,
        ]);
        $profile->serviceAreas()->create(['lga' => 'Abakaliki']);

        return [$user, $profile];
    }
}
