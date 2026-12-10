<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Manager review outcome (lead_reviews.status).
 */
enum ReviewStatus: string
{
    use EnumHelpers;

    case Pending = 'pending';
    case OnHold = 'on_hold';
    case Reassigned = 'reassigned';
    case ReturnedToPool = 'returned_to_pool';
    case Closed = 'closed';
}
