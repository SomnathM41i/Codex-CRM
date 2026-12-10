<?php

namespace Tests\Unit;

use App\Support\Phone\PhoneNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhoneNormalizerTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string, 2: ?string, 3: ?string}> */
    public static function numbers(): array
    {
        return [
            'indian national' => ['9876543210', 'IN', '+919876543210', 'IN'],
            'indian with spaces' => ['98765 43210', 'IN', '+919876543210', 'IN'],
            'indian trunk zero' => ['09876543210', 'IN', '+919876543210', 'IN'],
            'indian with +91' => ['+91-98765-43210', 'IN', '+919876543210', 'IN'],
            'international 00 prefix' => ['00919876543210', 'IN', '+919876543210', 'IN'],
            'uae number for an indian org' => ['+971501234567', 'IN', '+971501234567', 'AE'],
            'uk number' => ['+44 7400 123456', 'IN', '+447400123456', 'GB'],
            'too short' => ['12345', 'IN', null, null],
            'letters' => ['call me', 'IN', null, null],
            'empty' => ['', 'IN', null, null],
        ];
    }

    #[DataProvider('numbers')]
    public function test_numbers_are_normalized_to_e164(string $raw, string $country, ?string $e164, ?string $detected): void
    {
        $result = (new PhoneNormalizer)->normalize($raw, $country);

        $this->assertSame($e164, $result?->e164);
        $this->assertSame($detected, $result?->country);
        if ($result !== null) {
            $this->assertSame($raw, $result->raw);
        }
    }
}
