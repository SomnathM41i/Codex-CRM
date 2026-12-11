<?php

namespace App\Queries\Dashboard;

use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\CorrectionStatus;
use App\Enums\FollowupStatus;
use App\Enums\LeadAssignmentState;
use App\Enums\LeadVisibilityScope;
use App\Enums\ReportLevel;
use App\Enums\ReviewStatus;
use App\Models\LeadCorrectionRequest;
use App\Models\LeadFollowup;
use App\Models\User;
use App\Queries\Reports\PerformanceReport;
use App\Queries\Reports\PipelineReport;
use App\Queries\VisibleLeadsQuery;
use App\Support\Assignments\AssignmentAuthority;
use App\Support\Reports\ReportAccess;
use App\Support\Reports\ReportPeriod;
use App\Support\Reports\ReportScope;
use Illuminate\Support\Facades\DB;

/**
 * What the dashboard shows, by what the user is allowed to do (§5.13):
 *  - everyone with lead access: their visible leads by assignment state;
 *  - people who work leads (leads.work): their own queue and today's work;
 *  - people with team or organization reports: today and this month for their scope,
 *    and the most active people this month;
 *  - reviewers / correction reviewers: what is waiting for them.
 * Each block is computed only when the user holds the matching permission.
 */
final class DashboardQuery
{
    public function __construct(
        private readonly VisibleLeadsQuery $visibleLeads,
        private readonly ReportAccess $reports,
        private readonly PerformanceReport $performance,
        private readonly PipelineReport $pipeline,
        private readonly AssignmentAuthority $authority,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user, string $timezone): array
    {
        $level = $this->reports->level($user);

        return [
            'leadSummary' => $this->leadSummary($user),
            'work' => $this->visibleLeads->scope($user) !== LeadVisibilityScope::None && $user->checkPermissionTo(VisibleLeadsQuery::WORK)
                ? $this->work($user, $timezone) : null,
            'team' => in_array($level, [ReportLevel::Organization, ReportLevel::Team], true)
                ? $this->team($user, $timezone) : null,
            'queues' => $this->queues($user),
            'reportLevel' => $level->value,
        ];
    }

    /** @return array<string, mixed> */
    private function leadSummary(User $user): array
    {
        $byState = $this->visibleLeads->for($user)->toBase()
            ->selectRaw('assignment_state, count(*) as total')
            ->groupBy('assignment_state')
            ->pluck('total', 'assignment_state');

        return [
            'scope' => $this->visibleLeads->scope($user)->value,
            'total' => (int) $byState->sum(),
            'byState' => collect(LeadAssignmentState::cases())
                ->map(fn (LeadAssignmentState $state) => [
                    'state' => $state->value,
                    'label' => $state->label(),
                    'total' => (int) ($byState[$state->value] ?? 0),
                ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function work(User $user, string $timezone): array
    {
        $now = now();
        $endOfDay = $now->setTimezone($timezone)->endOfDay()->utc();

        $active = fn () => DB::table('lead_assignments as a')
            ->join('leads as l', 'l.current_assignment_id', '=', 'a.id')
            ->where('a.organization_id', $user->organization_id)
            ->where('l.organization_id', $user->organization_id)
            ->whereNull('l.deleted_at')
            ->where('a.kind', AssignmentKind::Telecaller->value)
            ->where('a.assignee_id', $user->id)
            ->where('a.status', AssignmentStatus::Active->value)
            ->where('a.expires_at', '>', $now);

        $followups = fn () => LeadFollowup::query()
            ->where('status', FollowupStatus::Pending->value)
            ->where('assigned_to', $user->id)
            ->whereIn('lead_id', $this->visibleLeads->for($user)->select('leads.id'));

        $own = new ReportScope(ReportLevel::Own, (int) $user->organization_id, $user->id, userId: $user->id);
        $today = $this->performance->run($own, ReportPeriod::today($timezone), includeIdle: false)['totals'];
        $month = $this->performance->run($own, ReportPeriod::monthToDate($timezone), includeIdle: false)['totals'];

        return [
            'activeLeads' => $active()->count(),
            'expiringSoon' => $active()->where('a.expires_at', '<=', $now->addHours((int) config('crm.reports.expiring_soon_hours')))->count(),
            'expiringHours' => (int) config('crm.reports.expiring_soon_hours'),
            'overdue' => $followups()->where('scheduled_at', '<', $now)->count(),
            'dueToday' => $followups()->where('scheduled_at', '>=', $now)->where('scheduled_at', '<=', $endOfDay)->count(),
            'today' => ['calls' => $today['calls'], 'connected' => $today['connected'], 'talk_seconds' => $today['talk_seconds'], 'followups_done' => $today['followups_done']],
            'month' => ['converted' => $month['converted'], 'calls' => $month['calls'], 'assigned' => $month['assigned']],
        ];
    }

    /** @return array<string, mixed> */
    private function team(User $user, string $timezone): array
    {
        $scope = $this->reports->scope($user);
        $month = ReportPeriod::monthToDate($timezone);
        $monthly = $this->performance->run($scope, $month, includeIdle: false);
        $pipeline = $this->pipeline->run($scope, $month, $user);

        $leaders = array_values(array_filter($monthly['rows'], fn (array $r) => $r['calls'] + $r['converted'] + $r['followups_done'] > 0));

        return [
            'level' => $scope->level->value,
            'today' => $this->performance->run($scope, ReportPeriod::today($timezone), includeIdle: false)['totals'],
            'month' => $monthly['totals'],
            'newLeads' => $pipeline['total'] ?? 0,
            'leaders' => array_slice($leaders, 0, (int) config('crm.reports.leaderboard_size')),
        ];
    }

    /** @return array<string, int|null> */
    private function queues(User $user): array
    {
        return [
            'reviews' => $this->authority->canReviewAnything($user)
                ? $this->authority->reviews($user)->where('lead_reviews.status', ReviewStatus::Pending->value)->count()
                : null,
            'corrections' => $user->checkPermissionTo('corrections.review')
                ? LeadCorrectionRequest::query()->where('status', CorrectionStatus::Pending->value)
                    ->whereIn('lead_id', $this->visibleLeads->for($user)->select('leads.id'))->count()
                : null,
        ];
    }
}
