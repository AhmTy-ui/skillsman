<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServiceRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category_id' => ['required', 'uuid', Rule::exists('service_categories', 'id')->where('is_active', true)],
            'title' => ['required', 'string', 'min:5', 'max:150'],
            'description' => ['required', 'string', 'min:10', 'max:3000'],
            'lga' => ['required', 'string', Rule::in(config('skillsman.launch_lgas'))],
            'area_text' => ['nullable', 'string', 'max:150'],
            'exact_address' => ['nullable', 'string', 'max:500'],
            'access_notes' => ['nullable', 'string', 'max:1000'],
            'preferred_start_at' => ['nullable', 'date', 'after:now'],
            'preferred_end_at' => ['nullable', 'date', 'after:preferred_start_at'],
            'provider_ids' => ['sometimes', 'array', 'max:'.config('skillsman.marketplace.max_invites_per_request')],
            'provider_ids.*' => ['uuid', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return ['lga.in' => 'Skillsman is not yet available in this area.'];
    }

    /** Fields mapped onto the ServiceRequest model. */
    public function requestData(): array
    {
        $data = $this->safe()->only(['category_id', 'title', 'description', 'lga', 'area_text', 'access_notes', 'preferred_start_at', 'preferred_end_at']);
        $data['exact_address_encrypted'] = $this->validated('exact_address');

        return $data;
    }
}
