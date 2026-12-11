<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Role of a user inside a SALES team.
 */
enum TeamMemberRole: string
{
    use EnumHelpers;

    case Manager = 'manager';
    case Telecaller = 'telecaller';
}
