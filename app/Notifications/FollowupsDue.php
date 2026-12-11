<?php

namespace App\Notifications;

use App\Support\Notifications\NotificationTypes;

/**
 * "N follow-ups are due soon" / "N follow-ups are overdue": one per person and kind per run,
 * grouped (§11).
 */
class FollowupsDue extends CrmNotification
{
    public const DUE_SOON = NotificationTypes::FOLLOWUPS_DUE_SOON;

    public const OVERDUE = NotificationTypes::FOLLOWUPS_OVERDUE;

    /**
     * @param  list<int>  $followupIds
     */
    public function __construct(
        int $organizationId,
        public readonly string $kind,
        public readonly array $followupIds,
        public readonly string $firstAt,
        public readonly int $parked,
    ) {
        parent::__construct($organizationId);
    }

    public function type(): string
    {
        return $this->kind;
    }

    protected function payload(): array
    {
        return [
            'count' => count($this->followupIds),
            'followup_ids' => array_slice($this->followupIds, 0, 50),
            'first_at' => $this->firstAt,
            'parked' => $this->parked, // follow-ups on leads waiting for review or on hold
        ];
    }
}
