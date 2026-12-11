<?php

namespace App\Actions\Followups;

use App\Enums\FollowupStatus;
use App\Models\LeadFollowup;
use App\Models\Organization;
use App\Notifications\FollowupsDue;
use App\Support\Followups\FollowupRecipients;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Follow-up reminders (§5.12), every 5 minutes from cron:
 *  - due soon: pending follow-ups due within the organization's "followup_reminder_minutes"
 *    (0 turns these off), once each (reminder_sent_at);
 *  - overdue: pending follow-ups past their time plus a grace period, once each
 *    (overdue_notified_at).
 * One grouped notification per person and kind per run. Rows are marked under a lock before
 * anyone is notified, so a follow-up is never announced twice.
 */
final class SendFollowupReminders
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly FollowupRecipients $recipients,
    ) {}

    /** @return array{due: int, overdue: int} people notified */
    public function handle(?Carbon $now = null): array
    {
        $now ??= Carbon::now();
        $organizationId = $this->tenant->id() ?? throw new \LogicException('Follow-up reminders need a tenant.');
        $organization = Organization::query()->findOrFail($organizationId);
        if (! $organization->isActive()) {
            return ['due' => 0, 'overdue' => 0];
        }

        $minutes = (int) $organization->setting('followup_reminder_minutes');
        $grace = max(0, (int) config('crm.communications.overdue_grace_minutes'));

        $due = $minutes < 1 ? 0 : $this->send($organizationId, FollowupsDue::DUE_SOON, 'reminder_sent_at', fn ($q) => $q
            ->where('scheduled_at', '>', $now)
            ->where('scheduled_at', '<=', $now->copy()->addMinutes($minutes)));

        $overdue = $this->send($organizationId, FollowupsDue::OVERDUE, 'overdue_notified_at', fn ($q) => $q
            ->where('scheduled_at', '<=', $now->copy()->subMinutes($grace)));

        return ['due' => $due, 'overdue' => $overdue];
    }

    /**
     * @param  \Closure(Builder<LeadFollowup>): mixed  $window
     */
    private function send(int $organizationId, string $kind, string $column, \Closure $window): int
    {
        return DB::transaction(function () use ($organizationId, $kind, $column, $window) {
            $query = LeadFollowup::query()->where('status', FollowupStatus::Pending->value)->whereNull($column);
            $window($query);
            $followups = $query->orderBy('scheduled_at')->limit(max(1, (int) config('crm.communications.reminder_batch')))
                ->lockForUpdate()->with('lead:id,assignment_state,held_by')->get();
            if ($followups->isEmpty()) {
                return 0;
            }

            LeadFollowup::query()->whereIn('id', $followups->modelKeys())->update([$column => now()]);

            $first = $followups->keyBy('id');
            $notified = 0;
            foreach ($this->recipients->group($followups) as $group) {
                $firstAt = $first->only($group['ids'])->min('scheduled_at');
                $group['user']->notify(new FollowupsDue($organizationId, $kind, $group['ids'], (string) $firstAt?->toIso8601String(), $group['parked']));
                $notified++;
            }

            return $notified;
        });
    }
}
