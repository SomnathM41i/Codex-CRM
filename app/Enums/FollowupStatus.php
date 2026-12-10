<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Stored follow-up status. "Overdue" is deliberately NOT stored: a follow-up is overdue
 * when it is pending and scheduled_at < now (see LeadFollowup::isOverdue()).
 */
enum FollowupStatus: string
{
    use EnumHelpers;

    case Pending = 'pending';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
