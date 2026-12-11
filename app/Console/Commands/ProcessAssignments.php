<?php

namespace App\Console\Commands;

use App\Actions\Assignments\ExpireAssignments;
use App\Actions\Assignments\SendExpiryWarnings;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Every minute from cron (§10.2): expire assignments past their time and warn telecallers
 * whose leads expire soon. Runs inline — no queue worker is needed on shared hosting — and
 * stops after a time budget so a run never overlaps the next one for long.
 */
class ProcessAssignments extends Command
{
    protected $signature = 'crm:process-assignments {--seconds=45 : Stop starting new chunks after this many seconds}';

    protected $description = 'Expire lead assignments that are past their expiry and send expiry warnings';

    public function handle(TenantContext $tenant, ExpireAssignments $expire, SendExpiryWarnings $warnings): int
    {
        $deadline = microtime(true) + max(5, (int) $this->option('seconds'));
        $chunk = max(1, (int) config('crm.assignments.chunk_size'));

        // Which organizations have work: read without a tenant, then work inside each one.
        $due = $tenant->runWithoutTenant(fn () => DB::table('lead_assignments')
            ->where('kind', AssignmentKind::Telecaller->value)
            ->where('status', AssignmentStatus::Active->value)
            ->where('expires_at', '<=', now())
            ->distinct()->pluck('organization_id')->map(fn ($id) => (int) $id)->all());

        $expired = 0;
        foreach ($due as $organizationId) {
            $tenant->runAs($organizationId, function () use ($expire, $chunk, $deadline, &$expired) {
                while (microtime(true) < $deadline && ($done = $expire->chunk($chunk)) > 0) {
                    $expired += $done;
                }
            });
        }

        $warned = 0;
        $warnable = $tenant->runWithoutTenant(fn () => DB::table('lead_assignments')
            ->where('kind', AssignmentKind::Telecaller->value)
            ->where('status', AssignmentStatus::Active->value)
            ->whereNull('expiry_warning_sent_at')
            ->where('expires_at', '>', now())
            ->distinct()->pluck('organization_id')->map(fn ($id) => (int) $id)->all());
        foreach ($warnable as $organizationId) {
            if (microtime(true) >= $deadline) {
                break;
            }
            $warned += $tenant->runAs($organizationId, fn () => $warnings->handle());
        }

        $this->info("Expired {$expired} assignments; warned {$warned} telecallers.");

        return self::SUCCESS;
    }
}
