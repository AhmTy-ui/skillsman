<?php

namespace App\Models;

use App\Enums\ProviderVerificationStatus;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProviderProfile extends Model
{
    use HasFactory, HasUuids;

    /** verification_status, is_published, ratings and user_id are server-controlled. */
    protected $fillable = ['provider_type', 'public_name', 'description', 'years_experience'];

    protected function casts(): array
    {
        return [
            'verification_status' => ProviderVerificationStatus::class,
            'verification_expires_at' => 'datetime',
            'is_published' => 'boolean',
            'average_rating' => 'decimal:2',
            'review_count' => 'integer',
            'years_experience' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(ProviderService::class, 'provider_id');
    }

    public function serviceAreas(): HasMany
    {
        return $this->hasMany(ProviderServiceArea::class, 'provider_id');
    }

    public function availability(): HasMany
    {
        return $this->hasMany(ProviderAvailability::class, 'provider_id');
    }

    public function verificationSubmissions(): HasMany
    {
        return $this->hasMany(VerificationSubmission::class, 'provider_id');
    }

    public function invitedRequests(): BelongsToMany
    {
        return $this->belongsToMany(ServiceRequest::class, 'service_request_providers', 'provider_id', 'request_id')
            ->withPivot(['delivery_status', 'sent_at', 'responded_at', 'decline_reason']);
    }

    /** Publicly listable: published, account in good standing and not suspended by verification. */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->where('verification_status', '!=', ProviderVerificationStatus::Suspended->value)
            ->whereHas('user', fn (Builder $q) => $q->where('status', UserStatus::Active->value));
    }

    public function scopeServing(Builder $query, ?string $categoryId, ?string $lga): Builder
    {
        return $query
            ->when($categoryId, fn (Builder $q) => $q->whereHas('services', fn (Builder $s) => $s
                ->where('category_id', $categoryId)->where('is_active', true)))
            ->when($lga, fn (Builder $q) => $q->whereHas('serviceAreas', fn (Builder $a) => $a->where('lga', $lga)));
    }

    public function isPubliclyVisible(): bool
    {
        return $this->is_published
            && $this->verification_status !== ProviderVerificationStatus::Suspended
            && $this->user?->status === UserStatus::Active;
    }
}
