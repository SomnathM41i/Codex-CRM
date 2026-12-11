<?php

namespace App\Actions\Exports;

use App\Enums\ExportStatus;
use App\Jobs\Exports\GenerateLeadExport;
use App\Models\DataExport;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Exports\ExportAccess;
use App\Support\Exports\LeadExporter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Starts a lead export (decision M): checks the permission and limits, logs the request and
 * queues the job that builds the file. The scope comes from the user's permissions, never
 * from the request.
 */
final class RequestLeadExport
{
    public const TYPE = 'leads';

    public function __construct(
        private readonly ExportAccess $access,
        private readonly LeadExporter $exporter,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function handle(User $user, array $filters, string $format): DataExport
    {
        $scope = $this->access->scope($user) ?? throw new AuthorizationException(__('You are not allowed to export leads.'));
        $filters = LeadExporter::cleanFilters($filters);

        // One request at a time per user, so two quick clicks cannot pass the open-export limit together.
        return Cache::lock('data-export:user:'.$user->id, 10)->block(5, function () use ($user, $filters, $format, $scope) {
            $open = DataExport::query()->where('requested_by', $user->id)
                ->whereIn('status', [ExportStatus::Pending->value, ExportStatus::Processing->value])->count();
            if ($open >= (int) config('crm.exports.max_open_per_user')) {
                throw ValidationException::withMessages(['export' => __('You already have exports being prepared. Wait for them to finish first.')]);
            }

            $count = $this->exporter->query($user, $scope, $filters)->count();
            $max = (int) config('crm.exports.max_rows');
            if ($count === 0) {
                throw ValidationException::withMessages(['export' => __('No leads match these filters.')]);
            }
            if ($count > $max) {
                throw ValidationException::withMessages(['export' => __('These filters match :count leads; one export can hold at most :max. Narrow the filters (for example by date) and export in parts.', [
                    'count' => number_format($count), 'max' => number_format($max),
                ])]);
            }

            $export = DataExport::query()->create([
                'requested_by' => $user->id,
                'type' => self::TYPE,
                'scope' => $scope,
                'filters' => ['format' => $format, 'filters' => $filters],
                'status' => ExportStatus::Pending,
                'row_count' => $count,
            ]);

            $this->audit->record('export.requested', $export, [], [
                'type' => self::TYPE, 'scope' => $scope->value, 'format' => $format, 'filters' => $filters, 'estimated_rows' => $count,
            ]);

            GenerateLeadExport::dispatch((int) $export->organization_id, (int) $export->id);

            return $export;
        });
    }
}
