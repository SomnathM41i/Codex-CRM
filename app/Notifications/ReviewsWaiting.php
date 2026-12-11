<?php

namespace App\Notifications;

use App\Support\Notifications\NotificationTypes;

/**
 * Leads that entered the review queue since the last run: one per reviewer per run.
 */
class ReviewsWaiting extends CrmNotification
{
    public function __construct(
        int $organizationId,
        public readonly int $count,
        public readonly int $teams,
    ) {
        parent::__construct($organizationId);
    }

    public function type(): string
    {
        return NotificationTypes::REVIEWS_WAITING;
    }

    protected function payload(): array
    {
        return ['count' => $this->count, 'teams' => $this->teams];
    }
}
