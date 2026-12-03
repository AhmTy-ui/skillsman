<?php

namespace App\Actions\Identity;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserRole;
use App\Services\AuditLogger;
use App\Services\ContactVerificationService;
use Illuminate\Support\Facades\DB;

class RegisterUser
{
    public function __construct(
        private readonly ContactVerificationService $verification,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, email?: ?string, phone?: ?string, password: string}  $data
     */
    public function execute(array $data): User
    {
        $user = DB::transaction(function () use ($data) {
            $user = new User([
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'phone_e164' => $data['phone'] ?? null,
                'password' => $data['password'],
            ]);
            $user->forceFill([
                'status' => UserStatus::PendingContactVerification,
                'terms_version' => config('skillsman.terms_version'),
                'terms_accepted_at' => now(),
            ])->save();

            $profile = new Profile(['display_name' => $data['name']]);
            $profile->user()->associate($user)->save();

            // Every account starts as a customer. Staff roles are never self-selected.
            UserRole::forceCreate([
                'user_id' => $user->id,
                'role' => Role::Customer,
                'granted_at' => now(),
            ]);

            $this->audit->record('user.registered', $user, ['terms_version' => $user->terms_version], $user);

            return $user;
        });

        $this->verification->send($user, $user->email ? ContactVerificationService::CHANNEL_EMAIL : ContactVerificationService::CHANNEL_PHONE);

        return $user;
    }
}
