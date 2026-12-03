<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/** Provider application (POST) and profile update (PATCH). */
class ProviderProfileRequest extends FormRequest
{
    public const PROVIDER_TYPES = ['individual', 'business'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'provider_type' => [$required, 'in:'.implode(',', self::PROVIDER_TYPES)],
            'public_name' => [$required, 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'years_experience' => ['nullable', 'integer', 'min:0', 'max:70'],
            'is_published' => ['sometimes', 'boolean'],
        ];
    }
}
