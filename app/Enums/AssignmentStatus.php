<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Status of a lead_assignments row. "Open" statuses are protected by the
 * one-open-assignment-per-lead unique index (keep OPEN in sync with that migration).
 */
enum AssignmentStatus: string
{
    use EnumHelpers;

    case Active = 'active';
    case ExpiredPendingReview = 'expired_pending_review';
    case ExpiredReviewed = 'expired_reviewed';
    case Revoked = 'revoked';
    case Distributed = 'distributed';
    case Returned = 'returned';
    case Closed = 'closed';

    /** Statuses counted by the lead_assignments_one_open_per_lead_unique index. */
    public const OPEN = ['active', 'expired_pending_review'];

    public function isOpen(): bool
    {
        return in_array($this->value, self::OPEN, true);
    }
}
