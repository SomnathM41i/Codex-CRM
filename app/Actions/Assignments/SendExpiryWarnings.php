<?php

namespace App\Actions\Assignments;

use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Models\LeadAssignment;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\AssignmentsExpiringSoon;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Warns telecallers before their leads expire. The window is the organization's
 * "expiry_warning_hours" setting. One grouped notification per telecaller per run; every
 * assignment is warned once (expiry_warning_sent_at; extending an assignment clears it).
 */
final class SendExpiryWarnings
{
    public function __construct(private readonly TenantContext $tenant) {}

    /** @return int telecallers notified */
    public function handle(?Carbon $now = null): int
    {
        $now ??= Carbon::now();
        $organizationId = $this->tenant->id() ?? throw new \LogicException('Expiry warnings need a tenant.');
        $hours = (int) Organization::query()->findOrFail($organizationId)->setting('expiry_warning_hours');
        if ($hours < 1) {
            return 0;
        }

        $due = LeadAssignment::query()
            ->where('kind', AssignmentKind::Telecaller->value)
            ->where('status', AssignmentStatus::Active->value)
            ->whereNull('expiry_warning_sent_at')
            ->where('expires_at', '>', $now)
            ->where('expires_at', '<=', $now->copy()->addHours($hours))
            ->get(['id', 'assignee_id', 'expires_at']);

        $notified = 0;
        foreach ($due->groupBy('assignee_id') as $assigneeId => $assignments) {
            DB::transaction(function () use ($assigneeId, $assignments, $now, $organizationId, $hours) {
                // Marked first, under the same transaction: a second run cannot warn twice.
                $marked = LeadAssignment::query()->whereIn('id', $assignments->pluck('id'))->whereNull('expiry_warning_sent_at')
                    ->update(['expiry_warning_sent_at' => $now]);
                $user = User::query()->find($assigneeId);
                if ($marked > 0 && $user !== null && $user->isActive()) {
                    $user->notify(new AssignmentsExpiringSoon($organizationId, $marked, (string) $assignments->min('expires_at')?->toIso8601String(), $hours));
                }
            });
            $notified++;
        }

        return $notified;
    }
}
