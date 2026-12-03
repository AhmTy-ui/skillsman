<?php

namespace Tests\Feature\Api;

use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\ContactVerificationCodeNotification;
use App\Notifications\SecurityAlertNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct horse 42';

    public function test_register_login_and_verify_contact(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/register', [
            'name' => 'Ada Obi',
            'email' => ' Ada@Example.com ',
            'password' => self::PASSWORD,
            'accept_terms' => true,
        ])->assertStatus(202);

        $user = User::where('email', 'ada@example.com')->firstOrFail();
        $this->assertSame(UserStatus::PendingContactVerification, $user->status);
        $this->assertTrue($user->hasRole(\App\Enums\Role::Customer));

        $code = null;
        Notification::assertSentTo($user, ContactVerificationCodeNotification::class, function ($n) use (&$code) {
            $code = $n->code;

            return true;
        });

        $this->postJson('/api/v1/login', ['login' => 'ada@example.com', 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.status', 'pending_contact_verification')
            ->assertJsonPath('mfa_required', false);

        $this->postJson('/api/v1/contact-verification/confirm', ['channel' => 'email', 'code' => '000000' === $code ? '111111' : '000000'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_code');

        $this->postJson('/api/v1/contact-verification/confirm', ['channel' => 'email', 'code' => $code])
            ->assertOk()
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('email_verified', true);
    }

    public function test_registration_does_not_reveal_existing_accounts(): void
    {
        Notification::fake();
        $existing = User::factory()->create(['email' => 'taken@example.com']);

        $response = $this->postJson('/api/v1/register', [
            'name' => 'Someone Else',
            'email' => 'TAKEN@example.com',
            'password' => self::PASSWORD,
            'accept_terms' => true,
        ]);

        $response->assertStatus(202);
        $this->assertSame(1, User::where('email', 'taken@example.com')->count());
        Notification::assertSentTo($existing, SecurityAlertNotification::class);
        Notification::assertNotSentTo($existing, ContactVerificationCodeNotification::class);
    }

    public function test_phone_numbers_are_normalised_to_e164(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/register', [
            'name' => 'Phone User',
            'phone' => '0803 123 4567',
            'password' => self::PASSWORD,
            'accept_terms' => true,
        ])->assertStatus(202);

        $this->assertDatabaseHas('users', ['phone_e164' => '+2348031234567']);
    }

    public function test_login_failures_are_generic(): void
    {
        User::factory()->create(['email' => 'ada@example.com', 'password' => self::PASSWORD]);

        $wrongPassword = $this->postJson('/api/v1/login', ['login' => 'ada@example.com', 'password' => 'nope nope 1']);
        $unknown = $this->postJson('/api/v1/login', ['login' => 'nobody@example.com', 'password' => 'nope nope 1']);

        $wrongPassword->assertStatus(401)->assertJsonPath('code', 'invalid_credentials');
        $unknown->assertStatus(401)->assertJsonPath('code', 'invalid_credentials');
        $this->assertSame($wrongPassword->json('message'), $unknown->json('message'));
    }

    public function test_suspended_account_cannot_sign_in_or_use_existing_session(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com', 'password' => self::PASSWORD]);
        $user->forceFill(['status' => UserStatus::Suspended])->save();

        $this->postJson('/api/v1/login', ['login' => 'ada@example.com', 'password' => self::PASSWORD])
            ->assertStatus(403)
            ->assertJsonPath('code', 'account_unavailable');

        $this->actingAs($user)->getJson('/api/v1/me')
            ->assertStatus(403)
            ->assertJsonPath('code', 'account_unavailable');
    }

    public function test_errors_use_the_standard_envelope(): void
    {
        $response = $this->getJson('/api/v1/me', ['X-Request-Id' => 'test-request-123']);

        $response->assertStatus(401)
            ->assertJsonPath('code', 'unauthenticated')
            ->assertJsonPath('request_id', 'test-request-123')
            ->assertHeader('X-Request-Id', 'test-request-123');

        $this->postJson('/api/v1/register', [])
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['code', 'message', 'field_errors' => ['name', 'password', 'accept_terms'], 'request_id']);
    }

    public function test_staff_routes_require_mfa(): void
    {
        $verifier = User::factory()->withRole(\App\Enums\Role::Verifier)->create();

        $this->actingAs($verifier)->getJson('/api/v1/admin/verifications')
            ->assertStatus(403)
            ->assertJsonPath('code', 'mfa_setup_required');

        $customer = User::factory()->create();
        $this->actingAs($customer)->getJson('/api/v1/admin/verifications')->assertStatus(403);
    }
}
