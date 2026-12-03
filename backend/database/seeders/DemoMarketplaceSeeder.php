<?php

namespace Database\Seeders;

use App\Enums\PricingMode;
use App\Enums\ProviderVerificationStatus;
use App\Enums\Role;
use App\Models\ProviderProfile;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Seeder;

/**
 * Local-only demo data: one customer and a few providers in Abakaliki.
 * All demo accounts use the password "password123".
 */
class DemoMarketplaceSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->create(['name' => 'Ada Customer', 'email' => 'customer@example.test', 'password' => 'password123']);

        $providers = [
            ['Chinedu Electricals', 'electrical', ProviderVerificationStatus::IdentityChecked, 'House wiring and inverter installation'],
            ['Ngozi Plumbing Works', 'plumbing', ProviderVerificationStatus::SkillsEvidenceChecked, 'Leak repairs and pump installation'],
            ['Emeka Generator Clinic', 'generator-repair', ProviderVerificationStatus::Draft, 'Generator servicing'],
        ];

        foreach ($providers as $i => [$name, $slug, $status, $service]) {
            $user = User::factory()->create(['name' => $name, 'email' => 'provider'.($i + 1).'@example.test', 'password' => 'password123']);
            UserRole::forceCreate(['user_id' => $user->id, 'role' => Role::Provider, 'granted_at' => now()]);

            $profile = ProviderProfile::factory()->for($user)->create([
                'public_name' => $name,
                'verification_status' => $status,
                'is_published' => true,
            ]);
            $profile->services()->create([
                'category_id' => ServiceCategory::where('slug', $slug)->value('id'),
                'service_name' => $service,
                'pricing_mode' => PricingMode::Quote,
            ]);
            $profile->serviceAreas()->create(['lga' => 'Abakaliki', 'town_or_area' => 'Abakaliki town']);
        }
    }
}
