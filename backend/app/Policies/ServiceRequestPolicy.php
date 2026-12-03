<?php

namespace App\Policies;

use App\Enums\UserStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ServiceRequestPolicy
{
    public function create(User $user): bool
    {
        return $user->status === UserStatus::Active && $user->hasVerifiedContact();
    }

    /** Owner or an invited provider. Staff access goes through MFA-protected admin routes. */
    public function view(User $user, ServiceRequest $request): Response
    {
        if ($request->isOwnedBy($user)) {
            return Response::allow();
        }

        $provider = $user->providerProfile;

        // 404 rather than 403 so request IDs cannot be probed.
        return $provider !== null && $request->invitationFor($provider) !== null
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function cancel(User $user, ServiceRequest $request): bool
    {
        return $request->isOwnedBy($user);
    }

    public function quote(User $user, ServiceRequest $request): bool
    {
        $provider = $user->providerProfile;

        return $provider !== null
            && ! $request->isOwnedBy($user)
            && $request->invitationFor($provider) !== null;
    }
}
