<?php

namespace App\Actions\Assignments;

use App\Actions\Assignments\Concerns\LocksCurrentAssignment;
use App\Enums\AssignmentKind;
use App\Enums\LeadActivityType;
use App\Models\Lead;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\Assignments\AssignmentAuthority;
use App\Support\Assignments\AssignmentSettings;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Gives the telecaller more time (§5.5). expires_at moves; original_expires_at never changes.
 * Counted from the current expiry, or from now when that has already passed.
 */
final class ExtendAssignment
{
    use LocksCurrentAssignment;

    public function __construct(
        private readonly AssignmentAuthority $authority,
        private readonly AssignmentSettings $settings,
        private readonly LeadActivityRecorder $activity,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, Lead $lead, int $days, string $reason): void
    {
        $days = $this->settings->days($days);

        DB::transaction(function () use ($actor, $lead, $days, $reason) {
            [$locked, $assignment] = $this->lockCurrent($lead, AssignmentKind::Telecaller);
            if (! $this->authority->canManageAssignment($actor, $assignment)) {
                throw new AuthorizationException;
            }

            $old = $assignment->expires_at;
            $base = $old !== null && $old->isFuture() ? $old->copy() : now();
            $assignment->forceFill([
                'expires_at' => $base->addDays($days),
                'extension_count' => (int) $assignment->extension_count + 1,
                'expiry_warning_sent_at' => null,
            ])->save();

            $this->activity->record($locked, LeadActivityType::AssignmentExtended, $assignment, [
                'old' => $old?->toIso8601String(), 'new' => $assignment->expires_at?->toIso8601String(), 'days' => $days, 'reason' => $reason,
            ], $assignment, $actor->id);
            $this->audit->record('assignment.extended', $assignment, ['expires_at' => $old?->toIso8601String()], [
                'expires_at' => $assignment->expires_at?->toIso8601String(), 'days' => $days, 'reason' => $reason, 'lead_id' => $locked->id,
            ]);
        });
    }
}
