<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * The widest lead visibility a user holds (PROJECT_ARCHITECTURE.md §7):
 * all organization leads > leads of managed teams > own active assignments > nothing.
 */
enum LeadVisibilityScope: string
{
    use EnumHelpers;

    case Organization = 'organization';
    case Team = 'team';
    case Own = 'own';
    case None = 'none';
}
