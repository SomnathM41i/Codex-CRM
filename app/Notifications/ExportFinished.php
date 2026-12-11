<?php

namespace App\Notifications;

use App\Support\Notifications\NotificationTypes;

/**
 * An export is ready to download, or could not be created: to the person who asked.
 */
class ExportFinished extends CrmNotification
{
    public function __construct(
        int $organizationId,
        public readonly int $exportId,
        public readonly bool $failed,
        public readonly int $rows = 0,
        public readonly ?string $expiresAt = null,
        public readonly ?string $message = null,
    ) {
        parent::__construct($organizationId);
    }

    public function type(): string
    {
        return NotificationTypes::EXPORT_FINISHED;
    }

    protected function payload(): array
    {
        return ['export_id' => $this->exportId, 'failed' => $this->failed, 'rows' => $this->rows, 'expires_at' => $this->expiresAt, 'message' => $this->message];
    }
}
