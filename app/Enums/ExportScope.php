<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Data scope of an export.
 */
enum ExportScope: string
{
    use EnumHelpers;

    case Organization = 'organization';
    case Team = 'team';
}
