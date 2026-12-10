<?php

namespace App\Support\Phone;

/**
 * Result of normalizing a phone number.
 */
final readonly class NormalizedPhone
{
    public function __construct(
        public string $e164,     // +919876543210
        public string $country,  // IN
        public string $raw,      // as provided
    ) {}
}
