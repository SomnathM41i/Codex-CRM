<?php

namespace App\Support\Audit;

use App\Models\AuditLog;
use App\Support\Auth\Impersonation;
use App\Support\Tenancy\Exceptions\TenantMismatchException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Writes the system-wide audit trail (users, roles, settings, exports, support access…).
 * Lead-specific business events go to the lead timeline instead (LeadActivityRecorder).
 */
final class AuditLogger
{
    /** Attributes that must never be written into the audit log. */
    private const REDACTED = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * Old and new values of the attributes changed on a model that is about to be saved.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public static function changes(Model $model): array
    {
        $old = [];
        $new = [];

        foreach (array_keys($model->getDirty()) as $key) {
            $old[$key] = $model->getOriginal($key);
            $new[$key] = $model->getAttribute($key);
        }

        return [$old, $new];
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function record(
        string $action,
        ?Model $auditable = null,
        array $oldValues = [],
        array $newValues = [],
        ?int $organizationId = null,
    ): AuditLog {
        $organizationId ??= $auditable?->getAttribute('organization_id') ?? $this->tenant->id();

        if ($this->tenant->hasTenant() && $organizationId !== null && (int) $organizationId !== $this->tenant->id()) {
            throw new TenantMismatchException('Cannot write an audit entry for another organization.');
        }

        $request = app()->runningInConsole() ? null : request();

        // A Client Admin logged in as this user: keep the real actor on every entry.
        if ($request !== null && $request->hasSession() && $request->session()->has(Impersonation::SESSION_KEY)) {
            $newValues['impersonated_by'] = (int) $request->session()->get(Impersonation::SESSION_KEY);
        }

        return AuditLog::query()->create([
            'organization_id' => $organizationId,
            'user_id' => auth()->id(),
            'support_session_id' => $this->tenant->supportSessionId(),
            'action' => $action,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $oldValues === [] ? null : Arr::except($oldValues, self::REDACTED),
            'new_values' => $newValues === [] ? null : Arr::except($newValues, self::REDACTED),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }
}
