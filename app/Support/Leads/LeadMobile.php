<?php

namespace App\Support\Leads;

use App\Models\Lead;
use App\Models\Organization;
use App\Support\Phone\NormalizedPhone;
use App\Support\Phone\PhoneNormalizer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

/**
 * The mobile number rules for leads typed by people: normalized to E.164 with the
 * organization's default country, and unique within the organization (deleted leads count,
 * decision I). The database unique index is the final guard against two simultaneous saves.
 */
final class LeadMobile
{
    public function __construct(private readonly PhoneNormalizer $phones, private readonly TenantContext $tenant) {}

    public function normalizeOrFail(string $raw, string $field = 'mobile'): NormalizedPhone
    {
        $phone = $this->phones->normalize($raw, $this->defaultCountry());
        if ($phone === null) {
            throw ValidationException::withMessages([$field => __('Enter a valid mobile number. Numbers from other countries need their + country code.')]);
        }

        return $phone;
    }

    public function assertUnique(string $e164, ?Lead $except = null, string $field = 'mobile'): void
    {
        $taken = Lead::withTrashed()->where('mobile_e164', $e164)
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except?->getKey()))
            ->exists();

        if ($taken) {
            throw self::duplicate($field);
        }
    }

    public static function duplicate(string $field = 'mobile'): ValidationException
    {
        return ValidationException::withMessages([$field => __('A lead with this mobile number already exists in your organization.')]);
    }

    public function defaultCountry(): string
    {
        $country = Organization::query()->whereKey($this->tenant->id())->value('default_country');

        return (string) ($country ?: config('crm.defaults.country'));
    }
}
