<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The organization's audit trail (read-only). The lenient AuditLog scope limits it to this
 * organization; entries made by Codex platform staff appear without a person's name.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'action' => ['nullable', 'string', 'max:80'],
        ]);

        $logs = AuditLog::query()
            ->when($filters['action'] ?? null, fn (Builder $q, string $action) => $q->where('action', 'like', "{$action}%"))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        // Users of this organization only (lenient scope); anyone else is platform staff.
        $names = User::query()->withTrashed()->whereIn('id', $logs->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        return Inertia::render('organization/audit-log', [
            'logs' => $logs->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'actor' => $log->user_id === null ? __('System') : ($names[$log->user_id] ?? __('Codex support')),
                'subject_type' => $log->auditable_type,
                'subject_id' => $log->auditable_id,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at->toIso8601String(),
            ]),
            'filters' => $filters,
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
        ]);
    }
}
