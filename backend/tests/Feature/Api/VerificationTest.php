<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Http\Middleware\RequireStaffMfa;
use App\Models\AuditLog;
use App\Models\ProviderProfile;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_provider_submits_evidence_and_verifier_approves(): void
    {
        Notification::fake();
        Storage::fake('private');

        $providerUser = User::factory()->withRole(Role::Provider)->create();
        $provider = ProviderProfile::factory()->for($providerUser)->create();

        $submissionId = $this->actingAs($providerUser)
            ->postJson('/api/v1/providers/me/verification-submissions', ['requested_level' => 'identity_checked'])
            ->assertCreated()
            ->json('id');

        $this->actingAs($providerUser)->postJson("/api/v1/verification-submissions/{$submissionId}/submit")
            ->assertStatus(422)
            ->assertJsonPath('code', 'documents_required');

        $this->actingAs($providerUser)->post("/api/v1/verification-submissions/{$submissionId}/documents", [
            'document_type' => 'government_id',
            'file' => UploadedFile::fake()->create('national-id.pdf', 200, 'application/pdf'),
        ])->assertCreated()->assertJsonMissingPath('documents.0.object_key');

        $this->actingAs($providerUser)->postJson("/api/v1/verification-submissions/{$submissionId}/submit")
            ->assertOk()
            ->assertJsonPath('status', 'submitted');

        $verifier = $this->staffWithMfa(Role::Verifier);
        $mfa = [RequireStaffMfa::SESSION_KEY => time()];

        $this->actingAs($verifier)->withSession($mfa)->getJson('/api/v1/admin/verifications')
            ->assertOk()
            ->assertJsonPath('data.0.id', $submissionId);

        $this->actingAs($verifier)->withSession($mfa)->postJson("/api/v1/admin/verifications/{$submissionId}/assign")
            ->assertOk()
            ->assertJsonPath('status', 'in_review');

        $this->actingAs($verifier)->withSession($mfa)->postJson("/api/v1/admin/verifications/{$submissionId}/decision", [
            'decision' => 'approve',
            'granted_level' => 'identity_checked',
            'checks_performed' => ['identity_document', 'face_match'],
            'reason_code' => 'checks_passed',
            'reviewer_notes' => 'Internal: NIN slip matched.',
        ])->assertOk()->assertJsonPath('status', 'approved');

        $this->assertSame('identity_checked', $provider->fresh()->verification_status->value);
        $this->assertTrue(AuditLog::where('action', 'verification.decided')->exists());

        // Internal notes never reach the provider.
        $this->actingAs($providerUser)->getJson('/api/v1/providers/me/verification-submissions')
            ->assertOk()
            ->assertJsonMissingPath('0.reviewer_notes')
            ->assertJsonPath('0.status', 'approved');
    }

    public function test_provider_cannot_touch_another_providers_submission(): void
    {
        Storage::fake('private');

        $owner = User::factory()->withRole(Role::Provider)->create();
        ProviderProfile::factory()->for($owner)->create();
        $submissionId = $this->actingAs($owner)
            ->postJson('/api/v1/providers/me/verification-submissions', ['requested_level' => 'identity_checked'])
            ->json('id');

        $other = User::factory()->withRole(Role::Provider)->create();
        ProviderProfile::factory()->for($other)->create();

        $this->actingAs($other)->post("/api/v1/verification-submissions/{$submissionId}/documents", [
            'document_type' => 'government_id',
            'file' => UploadedFile::fake()->create('id.pdf', 10, 'application/pdf'),
        ])->assertForbidden();
    }

    public function test_mfa_challenge_unlocks_staff_routes(): void
    {
        $verifier = $this->staffWithMfa(Role::Verifier);
        $totp = app(TotpService::class);
        $code = $totp->codeAt($verifier->mfa_secret, intdiv(time(), 30));

        $this->actingAs($verifier)->getJson('/api/v1/admin/verifications')
            ->assertStatus(403)
            ->assertJsonPath('code', 'mfa_required');

        $this->actingAs($verifier)->postJson('/api/v1/mfa/challenge', ['code' => $code])->assertOk();
        $this->actingAs($verifier)->getJson('/api/v1/admin/verifications')->assertOk();
    }

    private function staffWithMfa(Role $role): User
    {
        $user = User::factory()->withRole($role)->create();
        $user->forceFill([
            'mfa_secret' => app(TotpService::class)->generateSecret(),
            'mfa_confirmed_at' => now(),
        ])->save();

        return $user;
    }
}
