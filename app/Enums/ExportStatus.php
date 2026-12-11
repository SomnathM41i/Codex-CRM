<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Status of a data export.
 */
enum ExportStatus: string
{
    use EnumHelpers;

    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Expired = 'expired';
}
