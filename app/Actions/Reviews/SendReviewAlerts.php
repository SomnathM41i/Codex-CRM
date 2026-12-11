<?php

namespace App\Actions\Reviews;

use App\Enums\ReviewStatus;
use App\Models\LeadReview;
use App\Notifications\ReviewsWaiting;
use App\Support\Followups\FollowupRecipients;
use App\Support\Notifications\Notify;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * "N leads are waiting for your review" (§11), every 5 minutes from cron. Covers every way a
 * lead reaches the queue (expiry, revocation, deactivation, reopening) in one place: reviews
 * not yet announced are marked under a lock, then grouped per reviewer — the managers of the
 * review's team, else the organization's reviewers. Must run inside the organization.
 */
final class SendReviewAlerts
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly FollowupRecipients $recipients,
    ) {}

    /** @return int people notified */
    public function handle(): int
    {
        $organizationId = $this->tenant->id() ?? throw new \LogicException('Review alerts need a tenant.');

        return DB::transaction(function () use ($organizationId) {
            $reviews = LeadReview::query()
                ->whereIn('status', [ReviewStatus::Pending->value, ReviewStatus::OnHold->value])
                ->whereNull('notified_at')
                ->orderBy('id')->limit(max(1, (int) config('crm.notifications.review_batch')))
                ->lockForUpdate()->get(['id', 'team_id', 'status']);
            if ($reviews->isEmpty()) {
                return 0;
            }

            LeadReview::query()->whereIn('id', $reviews->modelKeys())->update(['notified_at' => now()]);

            /** @var array<int, array{count: int, teams: array<int, true>}> $byUser */
            $byUser = [];
            // Leads put on hold already have someone holding them; only pending ones need a reviewer.
            foreach ($reviews->where('status', ReviewStatus::Pending)->groupBy(fn (LeadReview $r) => (int) $r->team_id) as $teamId => $group) {
                foreach ($this->recipients->reviewersOf($teamId === 0 ? null : $teamId) as $user) {
                    $byUser[$user->id] ??= ['count' => 0, 'teams' => []];
                    $byUser[$user->id]['count'] += $group->count();
                    $byUser[$user->id]['teams'][$teamId] = true;
                }
            }

            foreach ($byUser as $userId => $summary) {
                Notify::users($userId, new ReviewsWaiting($organizationId, $summary['count'], count($summary['teams'])));
            }

            return count($byUser);
        });
    }
}
