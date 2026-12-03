<?php

namespace App\Http\Requests\Api\V1;

use App\Support\ContactNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => ContactNormalizer::email($this->input('email')),
            'phone' => ContactNormalizer::phone($this->input('phone')),
        ]);
    }

    /**
     * Uniqueness is deliberately not validated here: a duplicate must not be revealed to the
     * caller. RegistrationController handles it without changing the response.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['nullable', 'required_without:phone', 'email:rfc', 'max:191'],
            'phone' => ['nullable', 'required_without:email', 'regex:/^\+[1-9]\d{7,14}$/'],
            'password' => ['required', 'string', 'max:200', Password::defaults()],
            'accept_terms' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a valid phone number, for example 0803 123 4567.',
            'accept_terms.accepted' => 'You need to accept the Terms and Privacy Notice to continue.',
        ];
    }
}
