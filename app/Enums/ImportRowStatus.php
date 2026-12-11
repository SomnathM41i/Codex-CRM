<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Status of one staged import row.
 */
enum ImportRowStatus: string
{
    use EnumHelpers;

    case Valid = 'valid';
    case Invalid = 'invalid';
    case DuplicateInFile = 'duplicate_in_file';
    case DuplicateExisting = 'duplicate_existing';
    case Imported = 'imported';
    case Failed = 'failed';
}
