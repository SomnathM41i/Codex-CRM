<?php

namespace App\Jobs\Exports;

use App\Enums\ExportScope;
use App\Enums\ExportStatus;
use App\Jobs\Concerns\TenantAware;
use App\Models\DataExport;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\ExportFinished;
use App\Support\Audit\AuditLogger;
use App\Support\Exports\ExportAccess;
use App\Support\Exports\ExportFiles;
use App\Support\Exports\LeadExporter;
use App\Support\Notifications\Notify;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Builds a lead export file (§5.13). Runs inside the export's organization and re-checks the
 * requester's permission first: an export requested before a role change or deactivation is
 * not built.
 */
class GenerateLeadExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAware;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(int $organizationId, public int $exportId)
    {
        $this->organizationId = $organizationId;
    }

    public function handle(ExportAccess $access, LeadExporter $exporter, AuditLogger $audit): void
    {
        $export = DataExport::query()->find($this->exportId);
        if ($export === null || $export->status !== ExportStatus::Pending) {
            return;
        }
        $export->forceFill(['status' => ExportStatus::Processing])->save();

        $user = User::query()->where('organization_id', $this->organizationId)->find($export->requested_by);
        $scope = $user === null ? null : $access->scope($user);
        if ($user === null || $scope === null) {
            $this->markFailed($export, __('The export was not created because the requester may no longer export data.'));

            return;
        }
        // Never wider than what was requested: an organization export stays organization-wide
        // only while the user still holds that permission; a team export never widens.
        $scope = $export->scope === $scope ? $scope : ExportScope::Team;

        $format = in_array($export->filters['format'] ?? null, LeadExporter::FORMATS, true) ? $export->filters['format'] : 'csv';
        $filters = is_array($export->filters['filters'] ?? null) ? $export->filters['filters'] : [];
        $timezone = Organization::query()->whereKey($this->organizationId)->value('timezone') ?? (string) config('app.timezone');

        $path = ExportFiles::newPath($export, $format);
        $disk = ExportFiles::disk();
        $disk->makeDirectory(dirname($path));
        $export->forceFill(['file_path' => $path])->save();

        $rows = $exporter->write($user, $exporter->query($user, $scope, $filters), $format, $disk->path($path), $timezone, (int) config('crm.exports.max_rows'));

        $export->forceFill([
            'status' => ExportStatus::Completed,
            'row_count' => $rows,
            'file_size' => $disk->size($path),
            'completed_at' => now(),
            'expires_at' => now()->addHours((int) config('crm.exports.expires_hours')),
        ])->save();

        $audit->record('export.completed', $export, [], ['rows' => $rows, 'requested_by' => $user->id]);
        Notify::users((int) $user->id, new ExportFinished($this->organizationId, (int) $export->id, false, $rows, $export->expires_at?->toIso8601String()));
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Data export failed', ['export_id' => $this->exportId, 'exception' => $exception]);

        app(TenantContext::class)->runAs($this->organizationId, function () {
            $export = DataExport::query()->find($this->exportId);
            if ($export !== null && in_array($export->status, [ExportStatus::Pending, ExportStatus::Processing], true)) {
                $this->markFailed($export, __('The export stopped because of an unexpected error. Please try again.'));
            }
        });
    }

    private function markFailed(DataExport $export, string $message): void
    {
        ExportFiles::delete($export);
        $export->forceFill(['status' => ExportStatus::Failed, 'file_path' => null, 'completed_at' => now()])->save();
        app(AuditLogger::class)->record('export.failed', $export, [], ['message' => $message]);
        Notify::users((int) $export->requested_by, new ExportFinished($this->organizationId, (int) $export->id, true, message: $message));
    }
}
