<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\BookingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionBookingRequest extends FormRequest
{
    public const DISPUTE_REASONS = ['no_show', 'poor_quality', 'scope_disagreement', 'price_disagreement', 'damage', 'safety', 'other'];

    public function authorize(): bool
    {
        return true;
    }

    /** Whether the transition is allowed for this actor is decided by the state machine, not here. */
    public function rules(): array
    {
        return [
            'to' => ['required', Rule::enum(BookingStatus::class)],
            'scheduled_for' => ['nullable', 'date', 'after:now'],
            'reason' => ['nullable', 'string', 'max:500'],
            'reason_code' => ['nullable', Rule::in(self::DISPUTE_REASONS)],
            'description' => ['nullable', 'string', 'max:3000'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
