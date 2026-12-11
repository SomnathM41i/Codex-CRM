<?php

namespace App\Support\Validation;

use App\Actions\Organizations\UpdateOrganization;
use Illuminate\Validation\Rule;
use libphonenumber\PhoneNumberUtil;

/**
 * Validation rules shared by several forms.
 */
final class CommonRules
{
    /** @return list<mixed> */
    public static function phone(): array
    {
        return ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s().]{6,32}$/'];
    }

    /** @return list<mixed> */
    public static function country(): array
    {
        return ['required', 'string', 'size:2', Rule::in(PhoneNumberUtil::getInstance()->getSupportedRegions())];
    }

    /** @return list<mixed> */
    public static function reason(): array
    {
        return ['required', 'string', 'min:3', 'max:500'];
    }

    /**
     * Organization profile + assignment defaults (platform form and Client Admin settings).
     *
     * @return array<string, list<mixed>>
     */
    public static function organizationProfile(): array
    {
        $max = (int) config('crm.organization_defaults.max_assignment_days');

        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => self::phone(),
            'address' => ['nullable', 'string', 'max:1000'],
            'timezone' => ['required', 'timezone:all'],
            'default_country' => self::country(),
            'settings' => ['required', 'array:'.implode(',', UpdateOrganization::SETTINGS)],
            'settings.default_assignment_days' => ['required', 'integer', 'min:1', "max:{$max}"],
            'settings.expiry_warning_hours' => ['required', 'integer', 'min:1', 'max:168'],
            'settings.followup_reminder_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
        ];
    }
}
