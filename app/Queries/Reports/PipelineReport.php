<?php

namespace App\Queries\Reports;

use App\Enums\LeadTemperature;
use App\Enums\ReportLevel;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\User;
use App\Queries\VisibleLeadsQuery;
use App\Support\Reports\ReportPeriod;
use App\Support\Reports\ReportScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Leads that came in during a period, by their current status, source and temperature
 * (§5.13). Organization level counts every lead (or one team's); team level counts the
 * leads of the viewer's teams, the same set the team lead list shows. Own level has no
 * pipeline: a telecaller's access ends with each assignment.
 */
final class PipelineReport
{
    public function __construct(private readonly VisibleLeadsQuery $visibleLeads) {}

    /**
     * @return array{total: int, stages: array<string, int>, statuses: list<array<string, mixed>>, sources: list<array<string, mixed>>, temperatures: list<array<string, mixed>>}|null
     */
    public function run(ReportScope $scope, ReportPeriod $period, User $viewer): ?array
    {
        if (! $scope->coversOthers()) {
            return null;
        }

        $base = fn (): Builder => $this->leads($scope, $viewer)
            ->where('leads.created_at', '>=', $period->start)
            ->where('leads.created_at', '<', $period->end);

        $byStatus = $base()->toBase()->selectRaw('lead_status_id as id, count(*) as total')->groupBy('lead_status_id')->pluck('total', 'id');
        $bySource = $base()->toBase()->selectRaw('lead_source_id as id, count(*) as total')->groupBy('lead_source_id')->pluck('total', 'id');
        $byTemperature = $base()->toBase()->selectRaw("coalesce(temperature, 'none') as id, count(*) as total")->groupByRaw("coalesce(temperature, 'none')")->pluck('total', 'id');

        $statuses = LeadStatus::query()->where('organization_id', $scope->organizationId)
            ->whereIn('id', $byStatus->keys())->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'color', 'stage']);
        $sources = LeadSource::query()->where('organization_id', $scope->organizationId)
            ->whereIn('id', $bySource->keys())->orderBy('name')->get(['id', 'name']);

        $stages = ['open' => 0, 'won' => 0, 'lost' => 0];
        foreach ($statuses as $status) {
            $stages[$status->stage->value] += (int) $byStatus[$status->id];
        }

        $temperatures = [];
        foreach ([...array_map(fn (LeadTemperature $t) => $t->value, LeadTemperature::cases()), 'none'] as $key) {
            if ((int) ($byTemperature[$key] ?? 0) > 0) {
                $temperatures[] = [
                    'key' => $key,
                    'label' => LeadTemperature::tryFrom($key)?->label() ?? __('Not rated'),
                    'total' => (int) $byTemperature[$key],
                ];
            }
        }

        return [
            'total' => (int) $byStatus->sum(),
            'stages' => $stages,
            'statuses' => $statuses->map(fn (LeadStatus $s) => ['id' => $s->id, 'name' => $s->name, 'color' => $s->color, 'stage' => $s->stage->value, 'total' => (int) $byStatus[$s->id]])->values()->all(),
            'sources' => $sources->map(fn (LeadSource $s) => ['id' => $s->id, 'name' => $s->name, 'total' => (int) $bySource[$s->id]])
                ->sortByDesc('total')->values()->all(),
            'temperatures' => $temperatures,
        ];
    }

    /**
     * @return Builder<Lead>
     */
    private function leads(ReportScope $scope, User $viewer): Builder
    {
        $query = Lead::query()->where('leads.organization_id', $scope->organizationId);

        return match (true) {
            $scope->level === ReportLevel::Team => $this->visibleLeads->underTeams($query, $scope->teamIds ?? [], $scope->teamFilter === null ? $viewer : null),
            $scope->teamIds !== null => $this->visibleLeads->underTeams($query, $scope->teamIds),
            default => $query,
        };
    }
}
