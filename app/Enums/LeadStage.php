<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Fixed stage behind every configurable lead status; drives business logic (won/lost close the lead).
 */
enum LeadStage: string
{
    use EnumHelpers;

    case Open = 'open';
    case Won = 'won';
    case Lost = 'lost';
}
