<?php

namespace App\Actions\Support;

use App\Models\SupportSession;
use App\Support\Audit\AuditLogger;

/**
 * Ends a support session before its expiry (by the platform user, or when they open another).
 */
final class EndSupportSession
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(SupportSession $session, string $why = 'ended'): void
    {
        if ($session->ended_at !== null) {
            return;
        }

        $session->forceFill(['ended_at' => now()])->save();
        $this->audit->record('support.ended', $session, [], ['why' => $why], (int) $session->organization_id);
    }
}
