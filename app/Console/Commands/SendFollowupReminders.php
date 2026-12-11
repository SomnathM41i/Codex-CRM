<?php

namespace App\Console\Commands;

use App\Actions\Followups\SendFollowupReminders as SendReminders;
use App\Enums\FollowupStatus;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Every 5 minutes from cron (§10.2): follow-up reminders and overdue notices. Runs inline (no
 * queue worker on shared hosting) and stops starting new organizations after a time budget.
 */
class SendFollowupReminders extends Command
{
    protected $signature = 'crm:send-followup-reminders {--seconds=45 : Stop starting new organizations after this many seconds}';

    protected $description = 'Send follow-up reminders and overdue notices';

    public function handle(TenantContext $tenant, SendReminders $reminders): int
    {
        $deadline = microtime(true) + max(5, (int) $this->option('seconds'));

        // Which organizations have work: read without a tenant, then work inside each one.
        // 1440 minutes is the largest reminder window an organization can choose.
        $organizations = $tenant->runWithoutTenant(fn () => DB::table('lead_followups')
            ->where('status', FollowupStatus::Pending->value)
            ->where('scheduled_at', '<=', now()->addMinutes(1440))
            ->where(fn ($q) => $q->whereNull('reminder_sent_at')->orWhereNull('overdue_notified_at'))
            ->distinct()->pluck('organization_id')->map(fn ($id) => (int) $id)->all());

        $due = $overdue = 0;
        foreach ($organizations as $organizationId) {
            if (microtime(true) >= $deadline) {
                break;
            }
            $sent = $tenant->runAs($organizationId, fn () => $reminders->handle());
            $due += $sent['due'];
            $overdue += $sent['overdue'];
        }

        $this->info("Sent {$due} due-soon reminders and {$overdue} overdue notices.");

        return self::SUCCESS;
    }
}
