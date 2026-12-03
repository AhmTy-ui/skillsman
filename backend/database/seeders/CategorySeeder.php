<?php

namespace Database\Seeders;

use App\Models\ServiceCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Pilot service taxonomy. Adding categories later is a data change, not a code change. */
class CategorySeeder extends Seeder
{
    private const CATEGORIES = [
        'Electrical' => 'Wiring, sockets, lighting, inverter and solar installation.',
        'Plumbing' => 'Leaks, pipes, taps, toilets, water tanks and pumps.',
        'Carpentry' => 'Doors, roofing timber, cabinets and furniture repair.',
        'Painting' => 'Interior and exterior painting and screeding.',
        'Tiling' => 'Floor and wall tiles.',
        'Masonry' => 'Block work, plastering and small building repairs.',
        'Welding & Fabrication' => 'Gates, burglary-proof bars and metal repairs.',
        'Generator Repair' => 'Petrol and diesel generator servicing and repair.',
        'Air Conditioning & Refrigeration' => 'AC installation and servicing, fridge and freezer repair.',
        'Home Cleaning' => 'Post-construction and general home cleaning.',
    ];

    public function run(): void
    {
        $order = 0;

        foreach (self::CATEGORIES as $name => $description) {
            ServiceCategory::updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'description' => $description, 'is_active' => true, 'sort_order' => $order += 10],
            );
        }
    }
}
