<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Staff routes require confirmed MFA and a recent MFA challenge in this session. */
class RequireStaffMfa
{
    public const SESSION_KEY = 'mfa_passed_at';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user?->hasMfaEnabled()) {
            throw ApiException::forbidden('mfa_setup_required', 'Set up two-step verification before using staff tools.');
        }

        $passedAt = $request->hasSession() ? (int) $request->session()->get(self::SESSION_KEY, 0) : 0;
        $maxAge = (int) config('skillsman.mfa.session_minutes') * 60;

        if ($passedAt === 0 || time() - $passedAt > $maxAge) {
            throw ApiException::forbidden('mfa_required', 'Enter your two-step verification code to continue.');
        }

        return $next($request);
    }
}
