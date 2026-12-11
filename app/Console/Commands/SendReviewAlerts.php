<?php

namespace App\Console\Commands;

use App\Actions\Reviews\SendReviewAlerts as SendAlerts;
use App\Enums\ReviewStatus;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Every 5 minutes from cron (§10.2): tells reviewers about leads that entered the review queue.
 */
class SendReviewAlerts extends Command
{
    protected $signature = 'crm:send-review-alerts {--seconds=45 : Stop starting new organizations after this many seconds}';

    protected $description = 'Notify reviewers about leads waiting for review';

    public function handle(TenantContext $tenant, SendAlerts $alerts): int
    {
        $deadline = microtime(true) + max(5, (int) $this->option('seconds'));

        $organizations = $tenant->runWithoutTenant(fn () => DB::table('lead_reviews')
            ->whereIn('status', [ReviewStatus::Pending->value, ReviewStatus::OnHold->value])
            ->whereNull('notified_at')
            ->distinct()->pluck('organization_id')->map(fn ($id) => (int) $id)->all());

        $notified = 0;
        foreach ($organizations as $organizationId) {
            if (microtime(true) >= $deadline) {
                break;
            }
            $notified += $tenant->runAs($organizationId, fn () => $alerts->handle());
        }

        $this->info("Notified {$notified} reviewers.");

        return self::SUCCESS;
    }
}
