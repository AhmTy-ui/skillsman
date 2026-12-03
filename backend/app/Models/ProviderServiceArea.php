<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderServiceArea extends Model
{
    use HasUuids;

    protected $fillable = ['lga', 'town_or_area', 'travel_radius_km'];

    protected function casts(): array
    {
        return ['travel_radius_km' => 'decimal:1'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_id');
    }
}
