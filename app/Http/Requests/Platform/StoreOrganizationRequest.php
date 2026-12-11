<?php

namespace App\Http\Requests\Platform;

use App\Support\Validation\CommonRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreOrganizationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            'default_country' => strtoupper((string) $this->input('default_country')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...CommonRules::organizationProfile(),
            'code' => ['required', 'string', 'min:2', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/', Rule::unique('organizations', 'code')],
            'business_type_id' => ['required', 'integer', Rule::exists('business_types', 'id')->where('is_active', true)],
            'admin' => ['required', 'array'],
            'admin.name' => ['required', 'string', 'max:150'],
            'admin.email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'admin.phone' => CommonRules::phone(),
            'admin.password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'admin.name' => 'admin name',
            'admin.email' => 'admin email',
            'admin.phone' => 'admin phone',
            'admin.password' => 'admin password',
            'settings.default_assignment_days' => 'default assignment days',
            'settings.expiry_warning_hours' => 'expiry warning hours',
            'settings.followup_reminder_minutes' => 'follow-up reminder minutes',
        ];
    }
}
