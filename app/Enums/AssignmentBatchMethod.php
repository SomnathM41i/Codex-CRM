<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * How a batch of assignments was created.
 */
enum AssignmentBatchMethod: string
{
    use EnumHelpers;

    case Manual = 'manual';
    case Selection = 'selection';
    case Quantity = 'quantity';
    case RoundRobin = 'round_robin';
    case Allocation = 'allocation';
}
