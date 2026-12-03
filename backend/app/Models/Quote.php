<?php

namespace App\Models;

use App\Enums\QuoteStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Quote extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'version' => 'integer',
            'labour_amount_kobo' => 'integer',
            'materials_amount_kobo' => 'integer',
            'transport_amount_kobo' => 'integer',
            'inspection_amount_kobo' => 'integer',
            'total_amount_kobo' => 'integer',
            'materials_estimated' => 'boolean',
            'valid_until' => 'datetime',
        ];
    }

    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class, 'request_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_id');
    }

    public function isExpired(): bool
    {
        return $this->valid_until->isPast();
    }

    /** Immutable record of exactly what the customer agreed to. */
    public function snapshot(): array
    {
        return [
            'quote_id' => $this->id,
            'version' => $this->version,
            'scope' => $this->scope,
            'exclusions' => $this->exclusions,
            'proposed_schedule' => $this->proposed_schedule,
            'materials_estimated' => $this->materials_estimated,
            'currency' => $this->currency,
            'labour_amount_kobo' => $this->labour_amount_kobo,
            'materials_amount_kobo' => $this->materials_amount_kobo,
            'transport_amount_kobo' => $this->transport_amount_kobo,
            'inspection_amount_kobo' => $this->inspection_amount_kobo,
            'total_amount_kobo' => $this->total_amount_kobo,
            'valid_until' => $this->valid_until->toIso8601ZuluString(),
        ];
    }
}
