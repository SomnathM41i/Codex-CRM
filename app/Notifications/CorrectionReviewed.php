<?php

namespace App\Notifications;

use App\Support\Notifications\NotificationTypes;

/**
 * A correction request was approved or rejected: to the person who asked.
 */
class CorrectionReviewed extends CrmNotification
{
    public function __construct(
        int $organizationId,
        public readonly int $leadId,
        public readonly string $field,
        public readonly bool $approved,
        public readonly ?string $note,
    ) {
        parent::__construct($organizationId);
    }

    public function type(): string
    {
        return NotificationTypes::CORRECTION_REVIEWED;
    }

    protected function payload(): array
    {
        return ['lead_id' => $this->leadId, 'field' => $this->field, 'approved' => $this->approved, 'note' => $this->note];
    }
}
