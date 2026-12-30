<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class OrganisationUpdateRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            // Store the phone as typed minus spaces and dashes, e.g. "+91 98765-43210" -> "+919876543210".
            'phone' => is_string($this->phone) && trim($this->phone) !== ''
                ? preg_replace('/[\s\-]/', '', $this->phone)
                : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            // Mobile or landline: optional +, then 6 to 15 digits.
            'phone' => ['nullable', 'string', 'regex:/^\+?\d{6,15}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a phone number with digits only, like 9876543210 or +91 44 2345 6789.',
        ];
    }
}
