<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * What telecallers may do with a custom field.
 */
enum CustomFieldAccess: string
{
    use EnumHelpers;

    case Hidden = 'hidden';
    case Read = 'read';
    case Edit = 'edit';
}
