<?php

namespace App\Console\Commands;

use App\Enums\ExportStatus;
use App\Models\DataExport;
use App\Support\Exports\ExportFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Hourly (§10.2): deletes export files past their expiry and marks exports that never
 * finished (no queue worker ran, or it died) as failed. The export rows stay as the log.
 */
class PruneExports extends Command
{
    protected $signature = 'crm:prune-exports';

    protected $description = 'Delete expired export files and fail exports that never finished';

    public function handle(TenantContext $tenant): int
    {
        $organizations = $tenant->runWithoutTenant(fn () => DB::table('data_exports')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', ExportStatus::Completed->value)->where('expires_at', '<=', now()))
                ->orWhere(fn ($q) => $q->whereIn('status', [ExportStatus::Pending->value, ExportStatus::Processing->value])
                    ->where('created_at', '<=', now()->subMinutes((int) config('crm.exports.stale_minutes')))))
            ->distinct()->pluck('organization_id')->map(fn ($id) => (int) $id)->all());

        $expired = $stale = 0;
        foreach ($organizations as $organizationId) {
            $tenant->runAs($organizationId, function () use (&$expired, &$stale) {
                DataExport::query()->where('status', ExportStatus::Completed->value)->where('expires_at', '<=', now())
                    ->each(function (DataExport $export) use (&$expired) {
                        ExportFiles::delete($export);
                        $export->forceFill(['status' => ExportStatus::Expired, 'file_path' => null])->save();
                        $expired++;
                    });

                DataExport::query()->whereIn('status', [ExportStatus::Pending->value, ExportStatus::Processing->value])
                    ->where('created_at', '<=', now()->subMinutes((int) config('crm.exports.stale_minutes')))
                    ->each(function (DataExport $export) use (&$stale) {
                        ExportFiles::delete($export);
                        $export->forceFill(['status' => ExportStatus::Failed, 'file_path' => null, 'completed_at' => now()])->save();
                        $stale++;
                    });
            });
        }

        $this->info("Removed {$expired} expired export files; marked {$stale} unfinished exports as failed.");

        return self::SUCCESS;
    }
}
