<?php

namespace App\Http\Controllers\Organization;

use App\Actions\Imports\CancelImport;
use App\Actions\Imports\ConfirmImport;
use App\Actions\Imports\SaveImportMapping;
use App\Actions\Imports\UploadImport;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\Imports\ImportMappingRequest;
use App\Http\Requests\Organization\Imports\UploadImportRequest;
use App\Models\LeadCategory;
use App\Models\LeadImport;
use App\Models\LeadImportRow;
use App\Models\LeadSource;
use App\Support\Audit\AuditLogger;
use App\Support\Imports\ImportColumns;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lead imports. imports.view shows history and counts only; row data (sample, preview,
 * error report) needs imports.create, because it can contain any customer in the file.
 */
class ImportController extends Controller
{
    private const PROBLEM_STATUSES = [ImportRowStatus::Invalid, ImportRowStatus::DuplicateInFile, ImportRowStatus::DuplicateExisting, ImportRowStatus::Failed];

    public function index(Request $request): Response
    {
        $imports = LeadImport::query()->with(['uploader:id,name', 'source:id,name'])
            ->latest('id')->paginate(20)
            ->through(fn (LeadImport $import) => $this->summary($import));

        return Inertia::render('organization/imports/index', [
            'imports' => $imports,
            'canCreate' => $request->user()?->can('imports.create') ?? false,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('organization/imports/create', [
            'limits' => ['maxFileMb' => (int) config('crm.imports.max_file_mb'), 'maxRows' => (int) config('crm.imports.max_rows')],
        ]);
    }

    public function store(UploadImportRequest $request, UploadImport $upload): RedirectResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        ['import' => $import, 'earlier' => $earlier] = $upload->handle($request->user(), $file);

        $redirect = redirect()->route('imports.show', $import);

        return $earlier === null ? $redirect : $redirect->with('warning', __('This same file was already uploaded on :date (import #:id). Existing leads will be reported as duplicates, not imported twice.', [
            'date' => $earlier->created_at?->toFormattedDayDateString(), 'id' => $earlier->id,
        ]));
    }

    public function show(Request $request, LeadImport $import): Response
    {
        $import->load(['uploader:id,name', 'source:id,name']);
        $canManage = $request->user()?->can('imports.create') ?? false;

        $props = [
            'import' => $this->summary($import),
            'canManage' => $canManage,
            'cancellable' => in_array($import->status, CancelImport::CANCELLABLE, true),
        ];

        if ($canManage && $import->status === ImportStatus::Mapping) {
            $columns = new ImportColumns;
            $props['mapping'] = [
                'headers' => $import->headers['columns'] ?? [],
                'sample' => $import->sample_rows ?? [],
                'targets' => $columns->targets(),
                'suggested' => $columns->suggest($import->headers['columns'] ?? []),
                'sources' => LeadSource::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'sourceId' => $import->lead_source_id,
            ];
        }

        if ($canManage && in_array($import->status, [ImportStatus::Ready, ImportStatus::Completed, ImportStatus::Failed], true)) {
            $props['rows'] = $this->rows($request, $import);
        }

        return Inertia::render('organization/imports/show', $props);
    }

    public function mapping(ImportMappingRequest $request, LeadImport $import, SaveImportMapping $save): RedirectResponse
    {
        $save->handle($import, $request->mapping(), (int) $request->validated('lead_source_id'));

        return redirect()->route('imports.show', $import)->with('success', __('Checking the rows. This page updates by itself.'));
    }

    public function remap(LeadImport $import, SaveImportMapping $save): RedirectResponse
    {
        $save->reopen($import);

        return redirect()->route('imports.show', $import);
    }

    public function confirm(LeadImport $import, ConfirmImport $confirm): RedirectResponse
    {
        $confirm->handle($import);

        return redirect()->route('imports.show', $import)->with('success', __('Import started. This page updates by itself.'));
    }

    public function cancel(LeadImport $import, CancelImport $cancel): RedirectResponse
    {
        $cancel->handle($import);

        return redirect()->route('imports.index')->with('success', __('Import cancelled. No leads were created.'));
    }

    public function errorReport(LeadImport $import, AuditLogger $audit): StreamedResponse
    {
        $audit->record('import.error_report_downloaded', $import);

        $headers = $import->headers['columns'] ?? [];
        $statuses = array_map(fn (ImportRowStatus $s) => $s->value, self::PROBLEM_STATUSES);
        $name = 'import-'.$import->id.'-problems-'.now()->format('Ymd-His').'.csv';

        // The body is written after the request pipeline (and its tenant context) has finished,
        // so the query re-enters the import's organization explicitly.
        $organizationId = (int) $import->organization_id;

        return response()->streamDownload(fn () => app(TenantContext::class)->runAs($organizationId, function () use ($import, $headers, $statuses) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\u{FEFF}"); // so Excel opens it as UTF-8
            fputcsv($out, [__('Row'), __('Result'), __('Problem'), ...$headers]);

            LeadImportRow::query()->where('lead_import_id', $import->id)->whereIn('status', $statuses)
                ->orderBy('row_number')
                ->chunk(1000, function ($rows) use ($out, $headers) {
                    foreach ($rows as $row) {
                        /** @var LeadImportRow $row */
                        $raw = array_pad($row->raw_data ?? [], count($headers), '');
                        fputcsv($out, array_map(self::safeCell(...), [
                            (string) $row->row_number, $row->status->label(), implode(' ', $row->errors ?? []), ...$raw,
                        ]));
                    }
                });

            fclose($out);
        }), $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Stops spreadsheet programs from running a cell as a formula (CSV injection).
     */
    private static function safeCell(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function rows(Request $request, LeadImport $import): array
    {
        $available = $import->status === ImportStatus::Ready
            ? [ImportRowStatus::Valid, ...self::PROBLEM_STATUSES]
            : self::PROBLEM_STATUSES;

        $filter = ImportRowStatus::tryFrom((string) $request->query('status')) ?? null;
        if ($filter === null || ! in_array($filter, $available, true)) {
            $filter = $import->status === ImportStatus::Ready && $import->invalid_count === 0 ? ImportRowStatus::Valid : ImportRowStatus::Invalid;
        }

        $categories = LeadCategory::query()->pluck('name', 'id');

        $page = LeadImportRow::query()->where('lead_import_id', $import->id)->where('status', $filter->value)
            ->orderBy('row_number')->paginate(50)->withQueryString()
            ->through(fn (LeadImportRow $row) => [
                'id' => $row->id,
                'row_number' => $row->row_number,
                'name' => $row->name,
                'mobile' => $row->mobile_e164 ?? $row->mobile_raw,
                'email' => $row->email,
                'location' => $row->location,
                'category' => $row->lead_category_id === null ? null : ($categories[$row->lead_category_id] ?? null),
                'errors' => $row->errors ?? [],
            ]);

        return [
            'filter' => $filter->value,
            'filters' => array_map(fn (ImportRowStatus $s) => ['value' => $s->value, 'label' => $s->label()], $available),
            'page' => $page,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(LeadImport $import): array
    {
        return [
            'id' => $import->id,
            'file' => $import->original_filename,
            'file_type' => $import->file_type,
            'status' => $import->status->value,
            'status_label' => $import->status->label(),
            'uploaded_by' => $import->uploader?->name,
            'source' => $import->source?->name,
            'total_rows' => $import->total_rows,
            'processed_row' => $import->last_processed_row,
            'prepared' => $import->prepared_path !== null,
            'valid_rows' => $import->valid_rows,
            'imported_count' => $import->imported_count,
            'invalid_count' => $import->invalid_count,
            'duplicate_in_file_count' => $import->duplicate_in_file_count,
            'duplicate_existing_count' => $import->duplicate_existing_count,
            'failed_count' => $import->failed_count,
            'failure_message' => $import->failure_message,
            'created_at' => $import->created_at?->toIso8601String(),
            'started_at' => $import->started_at?->toIso8601String(),
            'completed_at' => $import->completed_at?->toIso8601String(),
            'has_problems' => ($import->invalid_count + $import->duplicate_in_file_count + $import->duplicate_existing_count + $import->failed_count) > 0,
            'name' => Str::limit($import->original_filename, 60),
        ];
    }
}
