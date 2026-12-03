<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/** Amounts are in kobo. The total is always computed server-side and is not accepted here. */
class StoreQuoteRequest extends FormRequest
{
    private const MAX_KOBO = 100_000_000_00; // ₦100,000,000

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $amount = ['integer', 'min:0', 'max:'.self::MAX_KOBO];

        return [
            'labour_amount_kobo' => ['required', ...$amount],
            'materials_amount_kobo' => ['nullable', ...$amount],
            'transport_amount_kobo' => ['nullable', ...$amount],
            'inspection_amount_kobo' => ['nullable', ...$amount],
            'materials_estimated' => ['sometimes', 'boolean'],
            'scope' => ['required', 'string', 'min:10', 'max:3000'],
            'exclusions' => ['nullable', 'string', 'max:2000'],
            'proposed_schedule' => ['nullable', 'string', 'max:200'],
            'valid_until' => ['required', 'date', 'after:now', 'before_or_equal:'.now()->addDays((int) config('skillsman.marketplace.max_quote_validity_days'))->toDateTimeString()],
        ];
    }
}
