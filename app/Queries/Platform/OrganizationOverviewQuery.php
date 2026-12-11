<?php

namespace App\Queries\Platform;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Aggregate, per-organization numbers for platform staff (decision N): counts only, never
 * customer records. Uses the query builder on purpose: tenant models are not used on the
 * platform side, so tenant scopes are never bypassed.
 */
final class OrganizationOverviewQuery
{
    /**
     * Rows: id, name, code, status, created_at, business_type, active_users, leads (integers).
     *
     * @return LengthAwarePaginator<int|string, stdClass>
     */
    public function paginate(int $perPage = 25): LengthAwarePaginator
    {
        return DB::table('organizations as o')
            ->join('business_types as bt', 'bt.id', '=', 'o.business_type_id')
            ->whereNull('o.deleted_at')
            ->select(['o.id', 'o.name', 'o.code', 'o.status', 'o.created_at', 'bt.name as business_type'])
            ->selectSub($this->countPerOrganization('users', fn (Builder $q) => $q->where('status', 'active')), 'active_users')
            ->selectSub($this->countPerOrganization('leads'), 'leads')
            ->orderBy('o.name')
            ->paginate($perPage);
    }

    /**
     * @return array{organizations: int, active_organizations: int, active_users: int, leads: int}
     */
    public function totals(): array
    {
        return [
            'organizations' => DB::table('organizations')->whereNull('deleted_at')->count(),
            'active_organizations' => DB::table('organizations')->whereNull('deleted_at')->where('status', 'active')->count(),
            'active_users' => DB::table('users')->whereNotNull('organization_id')->whereNull('deleted_at')->where('status', 'active')->count(),
            'leads' => DB::table('leads')->whereNull('deleted_at')->count(),
        ];
    }

    private function countPerOrganization(string $table, ?callable $constraint = null): Builder
    {
        $query = DB::table($table)->selectRaw('count(*)')
            ->whereColumn("{$table}.organization_id", 'o.id')
            ->whereNull("{$table}.deleted_at");

        if ($constraint !== null) {
            $constraint($query);
        }

        return $query;
    }
}
