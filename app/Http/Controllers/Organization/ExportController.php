<?php

namespace App\Http\Controllers\Organization;

use App\Actions\Exports\RequestLeadExport;
use App\Enums\ExportScope;
use App\Enums\ExportStatus;
use App\Http\Controllers\Controller;
use App\Models\DataExport;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Exports\ExportAccess;
use App\Support\Exports\ExportFiles;
use App\Support\Exports\LeadExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Logged exports (decision M, §5.13). Everyone who may export sees their own exports;
 * organization-level exporters also see everyone's, as a log. Only the person who asked
 * for an export can download it, and only while they still may export.
 */
class ExportController extends Controller
{
    public function __construct(private readonly ExportAccess $access) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $scope = $this->access->scope($user);
        abort_if($scope === null, 403);

        $everyone = $scope === ExportScope::Organization && $request->query('who') === 'all';

        $exports = DataExport::query()
            ->when(! $everyone, fn ($q) => $q->where('requested_by', $user->id))
            ->with('requester:id,name')
            ->latest('id')
            ->paginate(25)->withQueryString()
            ->through(fn (DataExport $e) => [
                'id' => $e->id,
                'type' => $e->type,
                'scope' => $e->scope->value,
                'format' => $e->filters['format'] ?? 'csv',
                'filters' => $e->filters['filters'] ?? [],
                'status' => $e->status->value,
                'rows' => $e->row_count,
                'size' => $e->file_size,
                'requested_by' => $e->requester?->name,
                'mine' => (int) $e->requested_by === (int) $user->id,
                'created_at' => $e->created_at?->toIso8601String(),
                'completed_at' => $e->completed_at?->toIso8601String(),
                'expires_at' => $e->expires_at?->toIso8601String(),
                'downloads' => $e->download_count,
                'can_download' => $this->downloadable($e, $user),
            ]);

        return Inertia::render('organization/exports/index', [
            'exports' => $exports,
            'who' => $everyone ? 'all' : 'mine',
            'canSeeAll' => $scope === ExportScope::Organization,
            'scope' => $scope->value,
            'expiresHours' => (int) config('crm.exports.expires_hours'),
            'waiting' => DataExport::query()->where('requested_by', $user->id)
                ->whereIn('status', [ExportStatus::Pending->value, ExportStatus::Processing->value])->exists(),
        ]);
    }

    public function store(Request $request, RequestLeadExport $action): RedirectResponse
    {
        $data = $request->validate([
            'format' => ['required', Rule::in(LeadExporter::FORMATS)],
            'filters' => ['nullable', 'array'],
        ]);

        $action->handle($this->user($request), $data['filters'] ?? [], $data['format']);

        return redirect()->route('exports.index')->with('success', __('Your export is being prepared. It will appear here when it is ready.'));
    }

    public function download(Request $request, DataExport $export, AuditLogger $audit): StreamedResponse|RedirectResponse
    {
        $user = $this->user($request);
        // Someone else's export: as if it did not exist.
        abort_unless((int) $export->requested_by === (int) $user->id, 404);
        abort_if($this->access->scope($user) === null, 403);

        if (! $this->downloadable($export, $user) || ! ExportFiles::disk()->exists((string) $export->file_path)) {
            return redirect()->route('exports.index')->with('error', __('This export is no longer available. Please export again.'));
        }

        $export->forceFill(['download_count' => $export->download_count + 1, 'last_downloaded_at' => now()])->save();
        $audit->record('export.downloaded', $export, [], ['type' => $export->type, 'rows' => $export->row_count]);

        $format = $export->filters['format'] ?? 'csv';
        $name = $export->type.'-'.$export->id.'-'.$export->created_at?->format('Ymd-His').'.'.$format;

        return ExportFiles::disk()->download((string) $export->file_path, $name);
    }

    private function downloadable(DataExport $export, User $user): bool
    {
        return (int) $export->requested_by === (int) $user->id
            && $export->status === ExportStatus::Completed
            && $export->file_path !== null
            && $export->expires_at !== null && $export->expires_at->isFuture();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
