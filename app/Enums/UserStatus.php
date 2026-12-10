<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Login status of a user.
 */
enum UserStatus: string
{
    use EnumHelpers;

    case Active = 'active';
    case Inactive = 'inactive';
}
