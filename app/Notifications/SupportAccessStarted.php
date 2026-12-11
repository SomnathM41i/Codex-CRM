<?php

namespace App\Notifications;

use App\Support\Notifications\NotificationTypes;

/**
 * Codex support opened read-only access (decision N): to the organization's audit viewers. Always e-mailed.
 */
class SupportAccessStarted extends CrmNotification
{
    public function __construct(
        int $organizationId,
        public readonly int $sessionId,
        public readonly string $reason,
        public readonly string $expiresAt,
    ) {
        parent::__construct($organizationId);
    }

    public function type(): string
    {
        return NotificationTypes::SUPPORT_ACCESS;
    }

    protected function payload(): array
    {
        return ['session_id' => $this->sessionId, 'reason' => $this->reason, 'expires_at' => $this->expiresAt];
    }
}
