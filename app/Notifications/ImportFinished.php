<?php

namespace App\Notifications;

use App\Support\Notifications\NotificationTypes;

/**
 * An import finished or stopped: to the person who uploaded the file.
 */
class ImportFinished extends CrmNotification
{
    public function __construct(
        int $organizationId,
        public readonly int $importId,
        public readonly string $file,
        public readonly bool $failed,
        public readonly int $imported = 0,
        public readonly int $skipped = 0,
        public readonly ?string $message = null,
    ) {
        parent::__construct($organizationId);
    }

    public function type(): string
    {
        return NotificationTypes::IMPORT_FINISHED;
    }

    protected function payload(): array
    {
        return ['import_id' => $this->importId, 'file' => $this->file, 'failed' => $this->failed, 'imported' => $this->imported, 'skipped' => $this->skipped, 'message' => $this->message];
    }
}
