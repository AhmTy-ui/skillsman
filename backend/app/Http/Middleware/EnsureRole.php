<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Broad route access by role, e.g. `role:verifier,admin`. Per-record access is still
 * decided by policies; a role alone never authorizes access to every record.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $required = array_map(fn (string $r) => Role::from($r), $roles);

        if (! $request->user()?->hasRole(...$required)) {
            throw ApiException::forbidden('forbidden', 'You do not have access to this.');
        }

        return $next($request);
    }
}
