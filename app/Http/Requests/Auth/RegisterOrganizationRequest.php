<?php

namespace App\Http\Requests\Auth;

use App\Support\Validation\CommonRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Public organization sign-up: organization basics + the first Client Admin's account.
 * Assignment settings are not asked here; the organization starts with the platform defaults
 * and the admin can change them under Organization settings.
 */
class RegisterOrganizationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'default_country' => strtoupper((string) $this->input('default_country')),
            'admin' => [...(array) $this->input('admin', []), 'email' => strtolower(trim((string) data_get($this->input('admin'), 'email')))],
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'business_type_id' => ['required', 'integer', Rule::exists('business_types', 'id')->where('is_active', true)],
            'phone' => CommonRules::phone(),
            'address' => ['nullable', 'string', 'max:1000'],
            'default_country' => CommonRules::country(),
            'timezone' => ['required', 'timezone:all'],
            'admin' => ['required', 'array'],
            'admin.name' => ['required', 'string', 'max:150'],
            'admin.email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'admin.phone' => ['required', ...array_values(array_diff(CommonRules::phone(), ['nullable']))],
            'admin.password' => ['required', 'confirmed', Password::defaults()],
            // Honeypot: hidden from people, filled in by simple bots.
            'website' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'organization name',
            'business_type_id' => 'business type',
            'address' => 'city / address',
            'default_country' => 'country',
            'admin.name' => 'your name',
            'admin.email' => 'email',
            'admin.phone' => 'mobile number',
            'admin.password' => 'password',
        ];
    }
}
