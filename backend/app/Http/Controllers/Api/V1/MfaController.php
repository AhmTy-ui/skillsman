<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireStaffMfa;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\TotpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Staff TOTP enrolment and session challenge. Recovery codes are shown once and stored as
 * SHA-256 digests; each works a single time. MFA reset goes through an audited admin process.
 */
class MfaController extends Controller
{
    private const RECOVERY_CODE_COUNT = 8;

    public function __construct(
        private readonly TotpService $totp,
        private readonly AuditLogger $audit,
    ) {}

    public function setup(Request $request): JsonResponse
    {
        $user = $this->staff($request);

        if ($user->hasMfaEnabled()) {
            throw ApiException::conflict('mfa_already_enabled', 'Two-step verification is already set up.');
        }

        $secret = $this->totp->generateSecret();
        $user->forceFill(['mfa_secret' => $secret, 'mfa_confirmed_at' => null])->save();

        return response()->json([
            'secret' => $secret,
            'otpauth_uri' => $this->totp->provisioningUri($secret, $user->email ?? $user->phone_e164 ?? $user->id),
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $user = $this->staff($request);
        $code = $request->validate(['code' => ['required', 'digits:6']])['code'];

        if ($user->hasMfaEnabled() || ! $user->mfa_secret) {
            throw ApiException::conflict('mfa_not_pending', 'Start two-step verification setup first.');
        }

        if (! $this->totp->verify($user->mfa_secret, $code)) {
            throw ApiException::unprocessable('invalid_code', 'That code is not correct. Check your authenticator app.');
        }

        $codes = collect(range(1, self::RECOVERY_CODE_COUNT))->map(fn () => Str::upper(Str::random(5).'-'.Str::random(5)));

        $user->forceFill([
            'mfa_confirmed_at' => now(),
            'mfa_recovery_codes' => $codes->map(fn ($c) => hash('sha256', $c))->all(),
        ])->save();

        $this->passChallenge($request);
        $this->audit->record('mfa.enabled', $user, [], $user);

        return response()->json(['recovery_codes' => $codes->all()]);
    }

    public function challenge(Request $request): JsonResponse
    {
        $user = $this->staff($request);
        $data = $request->validate([
            'code' => ['required_without:recovery_code', 'nullable', 'digits:6'],
            'recovery_code' => ['required_without:code', 'nullable', 'string', 'max:20'],
        ]);

        if (! $user->hasMfaEnabled()) {
            throw ApiException::forbidden('mfa_setup_required', 'Set up two-step verification first.');
        }

        $ok = isset($data['code'])
            ? $this->totp->verify($user->mfa_secret, $data['code'])
            : $this->consumeRecoveryCode($user, $data['recovery_code']);

        if (! $ok) {
            $this->audit->record('mfa.challenge_failed', $user, [], $user);
            throw ApiException::unprocessable('invalid_code', 'That code is not correct.');
        }

        $this->passChallenge($request);
        $this->audit->record('mfa.challenge_passed', $user, ['method' => isset($data['code']) ? 'totp' : 'recovery_code'], $user);

        return response()->json(['message' => 'Verified.']);
    }

    private function staff(Request $request): User
    {
        $user = $request->user();

        if (! $user->isStaff()) {
            throw ApiException::forbidden('forbidden', 'Two-step verification is currently available for staff accounts.');
        }

        return $user;
    }

    private function consumeRecoveryCode(User $user, string $code): bool
    {
        $digest = hash('sha256', Str::upper(trim($code)));
        $remaining = collect($user->mfa_recovery_codes ?? []);
        $match = $remaining->first(fn ($stored) => hash_equals($stored, $digest));

        if (! $match) {
            return false;
        }

        $user->forceFill(['mfa_recovery_codes' => $remaining->reject(fn ($stored) => $stored === $match)->values()->all()])->save();

        return true;
    }

    private function passChallenge(Request $request): void
    {
        if ($request->hasSession()) {
            // Privilege level changed: rotate the session ID.
            $request->session()->regenerate();
            $request->session()->put(RequireStaffMfa::SESSION_KEY, time());
        }
    }
}
