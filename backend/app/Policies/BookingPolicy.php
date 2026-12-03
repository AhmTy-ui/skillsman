<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class BookingPolicy
{
    /** Booking parties only. Staff use the MFA-protected admin route (viewAsStaff). */
    public function view(User $user, Booking $booking): Response
    {
        return $booking->isParty($user) ? Response::allow() : Response::denyAsNotFound();
    }

    /** Support/admin read access for case handling; the controller audits every read. */
    public function viewAsStaff(User $user, Booking $booking): bool
    {
        return $user->hasRole(Role::Support, Role::Admin);
    }

    /** Status changes, change requests and reviews are party-only; staff act through dispute tools. */
    public function participate(User $user, Booking $booking): bool
    {
        return $booking->isParty($user);
    }
}
