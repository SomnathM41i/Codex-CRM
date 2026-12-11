<?php

namespace App\Notifications;

use App\Support\Notifications\NotificationTypes;

/**
 * Leads handed to someone in one action: one notification per recipient per action.
 */
class LeadsAssigned extends CrmNotification
{
    public function __construct(
        int $organizationId,
        public readonly int $count,
        public readonly string $kind,
        public readonly string $by,
        public readonly ?int $days,
        public readonly ?int $batchId = null,
    ) {
        parent::__construct($organizationId);
    }

    public function type(): string
    {
        return NotificationTypes::LEADS_ASSIGNED;
    }

    protected function payload(): array
    {
        return ['count' => $this->count, 'kind' => $this->kind, 'by' => $this->by, 'days' => $this->days, 'batch_id' => $this->batchId];
    }
}
