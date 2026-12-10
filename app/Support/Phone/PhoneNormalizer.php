<?php

namespace App\Support\Phone;

use InvalidArgumentException;
use libphonenumber\NumberParseException;
use Propaganistas\LaravelPhone\PhoneNumber;

/**
 * Normalizes mobile numbers to E.164 (decision J). Numbers without a leading "+"
 * are parsed with the organization's default country (India by default).
 * The E.164 value is the per-organization duplicate key for leads (decision I).
 */
final class PhoneNormalizer
{
    /**
     * @return NormalizedPhone|null null when the number is not valid for its country
     */
    public function normalize(?string $raw, string $defaultCountry): ?NormalizedPhone
    {
        $raw = trim((string) $raw);

        if ($raw === '') {
            return null;
        }

        // Accept the common "00" international prefix as "+".
        $candidate = str_starts_with($raw, '00') ? '+'.substr($raw, 2) : $raw;

        try {
            $phone = new PhoneNumber($candidate, strtoupper($defaultCountry));

            if (! $phone->isValid()) {
                return null;
            }

            return new NormalizedPhone(
                e164: $phone->formatE164(),
                country: (string) $phone->getCountry(),
                raw: $raw,
            );
        } catch (NumberParseException|InvalidArgumentException) {
            // unparseable number, or an invalid default country code
            return null;
        }
    }
}
