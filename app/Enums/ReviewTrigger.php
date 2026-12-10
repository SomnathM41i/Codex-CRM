<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * What put a lead into the manager review queue.
 */
enum ReviewTrigger: string
{
    use EnumHelpers;

    case Expired = 'expired';
    case Revoked = 'revoked';
    case UserDeactivated = 'user_deactivated';
}
