<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Lead temperature — fixed list, separate from status.
 */
enum LeadTemperature: string
{
    use EnumHelpers;

    case Hot = 'hot';
    case Warm = 'warm';
    case Cold = 'cold';
    case Junk = 'junk';
}
