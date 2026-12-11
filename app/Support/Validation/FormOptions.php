<?php

namespace App\Support\Validation;

use App\Actions\Organizations\UpdateOrganization;
use App\Models\Organization;
use DateTimeZone;
use libphonenumber\PhoneNumberUtil;

/**
 * Option lists and default values the organization forms need.
 */
final class FormOptions
{
    /** @return list<string> */
    public static function timezones(): array
    {
        return DateTimeZone::listIdentifiers();
    }

    /** @return list<string> */
    public static function countries(): array
    {
        $regions = PhoneNumberUtil::getInstance()->getSupportedRegions();
        sort($regions);

        return $regions;
    }

    /** @return array<string, int> */
    public static function settings(?Organization $organization = null): array
    {
        $values = [];

        foreach (UpdateOrganization::SETTINGS as $key) {
            $values[$key] = (int) ($organization?->setting($key) ?? config("crm.organization_defaults.{$key}"));
        }

        return $values;
    }

    /** @return array<string, mixed> */
    public static function organizationProfile(Organization $organization): array
    {
        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'code' => $organization->code,
            'status' => $organization->status->value,
            'email' => $organization->email,
            'phone' => $organization->phone,
            'address' => $organization->address,
            'timezone' => $organization->timezone,
            'default_country' => $organization->default_country,
            'settings' => self::settings($organization),
        ];
    }
}
