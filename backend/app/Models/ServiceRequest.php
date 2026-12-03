<?php

namespace App\Models;

use App\Enums\ServiceRequestStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ServiceRequest extends Model
{
    use HasUuids;

    /** customer_id and status are set by the server, never from request input. */
    protected $fillable = [
        'category_id',
        'title',
        'description',
        'lga',
        'area_text',
        'exact_address_encrypted',
        'access_notes',
        'preferred_start_at',
        'preferred_end_at',
    ];

    protected $hidden = ['exact_address_encrypted'];

    protected function casts(): array
    {
        return [
            'status' => ServiceRequestStatus::class,
            'exact_address_encrypted' => 'encrypted',
            'preferred_start_at' => 'datetime',
            'preferred_end_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'category_id');
    }

    public function invitedProviders(): BelongsToMany
    {
        return $this->belongsToMany(ProviderProfile::class, 'service_request_providers', 'request_id', 'provider_id')
            ->withPivot(['delivery_status', 'sent_at', 'responded_at', 'decline_reason']);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'request_id');
    }

    public function booking(): HasOne
    {
        return $this->hasOne(Booking::class, 'request_id');
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->customer_id === $user->id;
    }

    public function invitationFor(ProviderProfile $provider): ?object
    {
        return $this->invitedProviders()->where('provider_profiles.id', $provider->id)->first()?->pivot;
    }
}
