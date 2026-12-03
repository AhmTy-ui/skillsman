<?php

namespace App\Policies;

use App\Models\Quote;
use App\Models\User;

class QuotePolicy
{
    public function accept(User $user, Quote $quote): bool
    {
        return $quote->serviceRequest->isOwnedBy($user);
    }

    public function withdraw(User $user, Quote $quote): bool
    {
        return $quote->provider->user_id === $user->id;
    }
}
