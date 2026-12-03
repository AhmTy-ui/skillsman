<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'password123',
        ];
    }

    /** Status, verification and terms are not mass assignable, so they are set after making. */
    public function configure(): static
    {
        return $this->afterMaking(function (User $user) {
            $user->forceFill([
                'status' => $user->status ?? UserStatus::Active,
                'email_verified_at' => $user->email_verified_at ?? now(),
                'terms_version' => config('skillsman.terms_version'),
                'terms_accepted_at' => now(),
            ]);
        })->afterCreating(function (User $user) {
            if (! $user->roles()->exists()) {
                UserRole::forceCreate(['user_id' => $user->id, 'role' => Role::Customer, 'granted_at' => now()]);
            }
        });
    }

    public function unverified(): static
    {
        return $this->afterMaking(fn (User $user) => $user->forceFill([
            'status' => UserStatus::PendingContactVerification,
            'email_verified_at' => null,
        ]));
    }

    public function withRole(Role $role): static
    {
        return $this->afterCreating(function (User $user) use ($role) {
            UserRole::forceCreate(['user_id' => $user->id, 'role' => $role, 'granted_at' => now()]);
            $user->flushRoleCache();
        });
    }
}
