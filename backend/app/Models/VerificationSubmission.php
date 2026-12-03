<?php

namespace App\Models;

use App\Enums\SubmissionStatus;
use App\Enums\VerificationLevel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VerificationSubmission extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    protected $hidden = ['reviewer_notes'];

    protected function casts(): array
    {
        return [
            'status' => SubmissionStatus::class,
            'requested_level' => VerificationLevel::class,
            'granted_level' => VerificationLevel::class,
            'checks_performed' => 'array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(VerificationDocument::class, 'submission_id')->whereNull('deleted_at');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
