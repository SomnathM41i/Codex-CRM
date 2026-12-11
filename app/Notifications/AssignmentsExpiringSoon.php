<?php

namespace App\Notifications;

use App\Support\Notifications\NotificationTypes;

/**
 * "N of your leads expire within X hours": one per telecaller per run, grouped (§11).
 */
class AssignmentsExpiringSoon extends CrmNotification
{
    public function __construct(
        int $organizationId,
        public readonly int $count,
        public readonly string $firstExpiry,
        public readonly int $hours,
    ) {
        parent::__construct($organizationId);
    }

    public function type(): string
    {
        return NotificationTypes::ASSIGNMENTS_EXPIRING;
    }

    protected function payload(): array
    {
        return ['count' => $this->count, 'first_expiry' => $this->firstExpiry, 'hours' => $this->hours];
    }
}
