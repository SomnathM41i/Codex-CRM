<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Platform (Codex) staff roles. Authorized with Laravel Gates, never Spatie (PROJECT_ARCHITECTURE.md §7).
 */
enum PlatformRole: string
{
    use EnumHelpers;

    case SuperAdmin = 'super_admin';
}
