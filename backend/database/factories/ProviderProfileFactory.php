<?php

namespace Database\Factories;

use App\Enums\ProviderVerificationStatus;
use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProviderProfile>
 */
class ProviderProfileFactory extends Factory
{
    protected $model = ProviderProfile::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'provider_type' => 'individual',
            'public_name' => fake()->company(),
            'description' => fake()->sentence(12),
            'years_experience' => fake()->numberBetween(1, 20),
            'verification_status' => ProviderVerificationStatus::Draft,
            'is_published' => true,
        ];
    }
}
