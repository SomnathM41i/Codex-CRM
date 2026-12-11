<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Status of a lead correction request.
 */
enum CorrectionStatus: string
{
    use EnumHelpers;

    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
