<?php

namespace App\Http\Requests;

use App\Support\Validation\CommonRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Organization profile and assignment defaults (platform edit and Client Admin settings).
 */
class OrganizationProfileRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['default_country' => strtoupper((string) $this->input('default_country'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return CommonRules::organizationProfile();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'settings.default_assignment_days' => 'default assignment days',
            'settings.expiry_warning_hours' => 'expiry warning hours',
            'settings.followup_reminder_minutes' => 'follow-up reminder minutes',
        ];
    }
}
