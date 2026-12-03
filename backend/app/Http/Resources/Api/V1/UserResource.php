<?php

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The signed-in user's own account. Never used for other users. @mixin User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'display_name' => $this->profile?->display_name ?? $this->name,
            'preferred_language' => $this->profile?->preferred_language,
            'email' => $this->email,
            'phone' => $this->phone_e164,
            'status' => $this->status->value,
            'email_verified' => $this->email_verified_at !== null,
            'phone_verified' => $this->phone_verified_at !== null,
            'roles' => $this->roleNames()->values(),
            'is_staff' => $this->isStaff(),
            'mfa_enabled' => $this->hasMfaEnabled(),
            'provider_profile_id' => $this->providerProfile?->id,
            'terms_version' => $this->terms_version,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
