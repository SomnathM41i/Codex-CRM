<?php

namespace App\Http\Controllers\Organization;

use App\Enums\ExportStatus;
use App\Enums\ReportLevel;
use App\Http\Controllers\Controller;
use App\Models\DataExport;
use App\Models\User;
use App\Queries\Reports\PerformanceReport;
use App\Queries\Reports\PipelineReport;
use App\Support\Audit\AuditLogger;
use App\Support\Exports\ExportAccess;
use App\Support\Exports\LeadExporter;
use App\Support\Reports\ReportAccess;
use App\Support\Reports\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports (§5.13): performance per person and the lead pipeline for a period. Whose numbers
 * are shown comes from ReportAccess (reports.organization / .team / .own).
 */
class ReportController extends Controller
{
    public const EXPORT_TYPE = 'performance_report';

    public function __construct(
        private readonly ReportAccess $access,
        private readonly PerformanceReport $performance,
        private readonly PipelineReport $pipeline,
        private readonly ExportAccess $exports,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $scope = $this->access->scope($user, $request->query('team'));
        abort_if($scope->level === ReportLevel::None, 403);

        $timezone = $this->timezone($user);
        [$period, $clamped] = $this->period($request, $timezone);

        return Inertia::render('organization/reports/index', [
            'period' => ['from' => $period->fromDate, 'to' => $period->toDate, 'clamped' => $clamped, 'maxDays' => (int) config('crm.reports.max_range_days')],
            'level' => $scope->level->value,
            'team' => $scope->teamFilter,
            'teams' => $this->access->teams($user),
            'performance' => $this->performance->run($scope, $period),
            'pipeline' => $this->pipeline->run($scope, $period, $user),
            'canExport' => $this->exports->canExportReport($user, $scope),
        ]);
    }

    /**
     * The performance table as CSV. Aggregates only, but still an export: permissioned and logged.
     */
    public function export(Request $request, AuditLogger $audit): StreamedResponse
    {
        $user = $this->user($request);
        $scope = $this->access->scope($user, $request->query('team'));
        abort_unless($this->exports->canExportReport($user, $scope), 403);

        [$period] = $this->period($request, $this->timezone($user));
        $report = $this->performance->run($scope, $period);

        $filters = ['from' => $period->fromDate, 'to' => $period->toDate, 'team' => $scope->teamFilter];
        $export = DataExport::query()->create([
            'requested_by' => $user->id,
            'type' => self::EXPORT_TYPE,
            'scope' => $this->exports->scope($user),
            'filters' => ['format' => 'csv', 'filters' => $filters],
            'status' => ExportStatus::Completed,
            'row_count' => count($report['rows']),
            'completed_at' => now(),
            'download_count' => 1,
            'last_downloaded_at' => now(),
        ]);
        $audit->record('export.downloaded', $export, [], ['type' => self::EXPORT_TYPE, 'level' => $scope->level->value, ...$filters, 'rows' => count($report['rows'])]);

        $name = 'performance-'.$period->fromDate.'-to-'.$period->toDate.'.csv';

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\u{FEFF}");
            fputcsv($out, [__('Person'), __('Active'), __('Leads assigned'), __('Calls'), __('Connected'), __('Talk time (minutes)'),
                __('Follow-ups done'), __('Overdue now'), __('Converted'), __('Lost')]);
            foreach ([...$report['rows'], ['name' => __('Total'), 'active' => null, ...$report['totals']]] as $row) {
                fputcsv($out, array_map(LeadExporter::safeCell(...), [
                    $row['name'], $row['active'] === null ? '' : ($row['active'] ? __('Yes') : __('No')), $row['assigned'], $row['calls'], $row['connected'],
                    round($row['talk_seconds'] / 60, 1), $row['followups_done'], $row['overdue'], $row['converted'], $row['lost'],
                ]));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The requested days, or this month so far. Bad dates fall back to the default; a range
     * longer than the limit is shortened from the start.
     *
     * @return array{0: ReportPeriod, 1: bool}
     */
    private function period(Request $request, string $timezone): array
    {
        $default = ReportPeriod::monthToDate($timezone);
        $parse = function (mixed $value) use ($timezone): ?CarbonImmutable {
            if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
                return null;
            }
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $timezone);

            return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $value ? $date : null;
        };

        $from = $parse($request->query('from')) ?? CarbonImmutable::createFromFormat('!Y-m-d', $default->fromDate, $timezone);
        $to = $parse($request->query('to')) ?? CarbonImmutable::createFromFormat('!Y-m-d', $default->toDate, $timezone);
        assert($from instanceof CarbonImmutable && $to instanceof CarbonImmutable);

        if ($to->lessThan($from)) {
            [$from, $to] = [$to, $from];
        }

        $max = max(1, (int) config('crm.reports.max_range_days'));
        $clamped = false;
        if ($from->diffInDays($to) + 1 > $max) {
            $from = $to->subDays($max - 1);
            $clamped = true;
        }

        return [ReportPeriod::days($from->format('Y-m-d'), $to->format('Y-m-d'), $timezone), $clamped];
    }

    private function timezone(User $user): string
    {
        return $user->organization->timezone ?? (string) config('app.timezone');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
