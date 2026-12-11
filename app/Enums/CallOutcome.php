<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Outcome of a logged call.
 */
enum CallOutcome: string
{
    use EnumHelpers;

    case Answered = 'answered';
    case NotAnswered = 'not_answered';
    case Busy = 'busy';
    case SwitchedOff = 'switched_off';
    case InvalidNumber = 'invalid_number';
    case Interested = 'interested';
    case NotInterested = 'not_interested';

    /** Outcomes where the customer was reached (reports: "connected calls"). */
    public const CONNECTED = ['answered', 'interested', 'not_interested'];
}
