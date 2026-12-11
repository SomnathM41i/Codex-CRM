<?php

namespace App\Support\Exports;

use App\Enums\ExportScope;
use App\Enums\ReportLevel;
use App\Models\User;
use App\Support\Reports\ReportScope;
use App\Support\Tenancy\TenantContext;

/**
 * Who may take data out of the CRM (decision M, §5.13).
 *
 *  - exports.organization: any lead the user can see; organization-level reports.
 *  - exports.team: only leads of the teams the user manages; team-level reports.
 *  - Neither (telecallers by default): no exports at all.
 *  - Support mode (read-only tenant context): no exports, whatever the role.
 *
 * Checked when an export is requested, again when the background job builds it, and again
 * on every download, so a permission removed in between takes effect at once.
 */
final class ExportAccess
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function scope(User $user): ?ExportScope
    {
        if ($this->tenant->isReadOnly()
            || $user->organization_id === null
            || ! $user->isActive()
            || $this->tenant->id() !== (int) $user->organization_id) {
            return null;
        }

        return match (true) {
            $user->checkPermissionTo('exports.organization') => ExportScope::Organization,
            $user->checkPermissionTo('exports.team') => ExportScope::Team,
            default => null,
        };
    }

    public function canExportReport(User $user, ReportScope $report): bool
    {
        return match ($report->level) {
            ReportLevel::Organization => $this->scope($user) === ExportScope::Organization,
            ReportLevel::Team => $this->scope($user) !== null,
            default => false,
        };
    }
}
