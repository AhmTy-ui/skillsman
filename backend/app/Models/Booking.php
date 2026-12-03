<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\ChangeRequestStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'scheduled_for' => 'datetime',
            'accepted_total_kobo' => 'integer',
            'accepted_scope_snapshot' => 'array',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class, 'request_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_id');
    }

    public function acceptedQuote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'accepted_quote_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(BookingEvent::class)->orderBy('created_at');
    }

    public function changeRequests(): HasMany
    {
        return $this->hasMany(BookingChangeRequest::class)->orderBy('created_at');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function dispute(): HasOne
    {
        return $this->hasOne(Dispute::class);
    }

    public function isCustomer(User $user): bool
    {
        return $this->customer_id === $user->id;
    }

    public function isProvider(User $user): bool
    {
        return $this->provider?->user_id === $user->id;
    }

    public function isParty(User $user): bool
    {
        return $this->isCustomer($user) || $this->isProvider($user);
    }

    public function approvedChangesTotalKobo(): int
    {
        return (int) $this->changeRequests
            ->where('status', ChangeRequestStatus::Approved)
            ->sum('additional_amount_kobo');
    }

    public function currentTotalKobo(): int
    {
        return $this->accepted_total_kobo + $this->approvedChangesTotalKobo();
    }
}
