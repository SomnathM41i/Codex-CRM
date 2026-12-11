<?php

namespace App\Support\Reports;

use App\Enums\ReportLevel;
use App\Models\Team;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

/**
 * Decides whose numbers a user may see (§5.13). The widest permission wins:
 * reports.organization, then reports.team, then reports.own. A team filter from the request
 * can only narrow the result: a team manager can pick one of the teams they manage, an
 * organization-level viewer any team of the organization.
 */
final class ReportAccess
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function level(User $user): ReportLevel
    {
        return match (true) {
            ! $this->eligible($user) => ReportLevel::None,
            $user->checkPermissionTo('reports.organization') => ReportLevel::Organization,
            $user->checkPermissionTo('reports.team') => ReportLevel::Team,
            $user->checkPermissionTo('reports.own') => ReportLevel::Own,
            default => ReportLevel::None,
        };
    }

    public function scope(User $user, mixed $teamFilter = null): ReportScope
    {
        $level = $this->level($user);
        $organizationId = (int) $user->organization_id;
        $team = is_scalar($teamFilter) && ctype_digit((string) $teamFilter) ? (int) $teamFilter : null;
        $selectable = array_column($this->teams($user), 'id');
        $team = in_array($team, $selectable, true) ? $team : null;

        return match ($level) {
            ReportLevel::Organization => new ReportScope($level, $organizationId, $user->id, $team === null ? null : [$team], teamFilter: $team),
            ReportLevel::Team => new ReportScope($level, $organizationId, $user->id, $team === null ? $user->managedTeamIds() : [$team], teamFilter: $team),
            ReportLevel::Own => new ReportScope($level, $organizationId, $user->id, userId: $user->id),
            ReportLevel::None => new ReportScope($level, $organizationId, $user->id, []),
        };
    }

    /**
     * Teams the user may filter a report by.
     *
     * @return list<array{id: int, name: string}>
     */
    public function teams(User $user): array
    {
        $query = match ($this->level($user)) {
            ReportLevel::Organization => Team::query(),
            ReportLevel::Team => Team::query()->whereIn('id', $user->managedTeamIds()),
            default => null,
        };

        if ($query === null) {
            return [];
        }

        return $query->where('organization_id', $user->organization_id)->orderBy('name')->get(['id', 'name'])
            ->map(fn (Team $t) => ['id' => (int) $t->id, 'name' => $t->name])->values()->all();
    }

    private function eligible(User $user): bool
    {
        return $user->organization_id !== null
            && $user->isActive()
            && $this->tenant->id() === (int) $user->organization_id;
    }
}
