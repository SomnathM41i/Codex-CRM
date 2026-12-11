<?php

namespace App\Support\Assignments;

use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\LeadAssignmentState;
use App\Enums\LeadStage;
use App\Enums\LeadVisibilityScope;
use App\Enums\ReviewStatus;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadReview;
use App\Models\LeadStatus;
use App\Models\Team;
use App\Models\User;
use App\Queries\VisibleLeadsQuery;

/**
 * Props for the assignment parts of the UI: what the user may do and to whom.
 */
final class AssignmentPresenter
{
    public function __construct(
        private readonly AssignmentAuthority $authority,
        private readonly AssignmentSettings $settings,
        private readonly VisibleLeadsQuery $visibleLeads,
    ) {}

    /**
     * Recipients and limits for assign dialogs; null when the user cannot hand out leads.
     *
     * @return array<string, mixed>|null
     */
    public function options(User $user): ?array
    {
        if (! $this->authority->canAssignAnything($user)) {
            return null;
        }

        $all = $this->authority->managesAll($user);
        $managed = $user->managedTeamIds();

        return [
            'pool' => $all,
            'allocate' => $all,
            'distribute' => $this->authority->managesTeams($user),
            'telecallers' => $this->authority->telecallers($user)->values()
                ->map(fn (array $t) => [...$t, 'managed' => in_array($t['team_id'], $managed, true)])->all(),
            'managers' => $this->authority->managers($user)->values()->all(),
            'teams' => $this->authority->teams($user)->map(fn (Team $t) => [
                'id' => $t->id, 'name' => $t->name, 'managed' => in_array((int) $t->id, $managed, true),
            ])->values()->all(),
            'defaultDays' => $this->settings->defaultDays(),
            'maxDays' => $this->settings->maxDays(),
            'maxLeads' => (int) config('crm.assignments.max_leads_per_action'),
            'maxBulkRevoke' => (int) config('crm.assignments.max_bulk_revoke'),
        ];
    }

    /**
     * The assignment panel of one lead: what the user may do now and the full history.
     *
     * @return array<string, mixed>
     */
    public function forLead(User $user, Lead $lead): array
    {
        $current = $lead->current_assignment_id === null ? null : LeadAssignment::query()->find($lead->current_assignment_id);
        $open = $current !== null && $current->status === AssignmentStatus::Active;
        $closed = $lead->closed_at !== null;

        /** @var array<string, bool> $abilities */
        $abilities = [
            'assign' => ! $closed && $lead->assignment_state === LeadAssignmentState::Available && $this->authority->managesAll($user),
            'distribute' => ! $closed && $open && $current->kind === AssignmentKind::ManagerAllocation
                && (int) $current->assignee_id === (int) $user->id && $this->authority->managesTeams($user),
            'manage' => ! $closed && $open && $this->authority->canManageAssignment($user, $current),
            'returnAllocation' => ! $closed && $open && $this->authority->canReturnAllocation($user, $current),
        ];

        // Telecallers see only their own window on the lead, not who had it before.
        $showHistory = $this->visibleLeads->scope($user) !== LeadVisibilityScope::Own;

        $review = LeadReview::query()->where('lead_id', $lead->id)
            ->whereIn('status', [ReviewStatus::Pending->value, ReviewStatus::OnHold->value])
            ->with(['previousUser:id,name', 'team:id,name', 'decider:id,name'])->latest('id')->first();
        $canReview = $review !== null && $this->authority->canReview($user, $review);
        $abilities['review'] = $canReview;
        $abilities['reopen'] = $this->authority->canReopen($user, $lead);

        return [
            'abilities' => $abilities,
            'options' => in_array(true, $abilities, true) ? $this->options($user) : null,
            'review' => $review === null || $this->visibleLeads->scope($user) === LeadVisibilityScope::Own ? null : [
                'id' => $review->id,
                'status' => $review->status->value,
                'trigger' => $review->trigger->value,
                'trigger_label' => $review->trigger->label(),
                'team' => $review->team?->name,
                'previous_user' => $review->previousUser?->name,
                'since' => $review->created_at?->toIso8601String(),
                'decided_by' => $review->decider?->name,
                'reason' => $review->decision_reason,
            ],
            'reopenStatuses' => $abilities['reopen']
                ? LeadStatus::query()->where('is_active', true)->where('stage', LeadStage::Open->value)->orderBy('sort_order')->get(['id', 'name'])
                : [],
            'history' => $showHistory ? LeadAssignment::query()->where('lead_id', $lead->id)
                ->with(['assignee:id,name', 'assigner:id,name', 'team:id,name', 'endedBy:id,name'])
                ->orderByDesc('assigned_at')->orderByDesc('id')->limit(50)->get()
                ->map(fn (LeadAssignment $a) => [
                    'id' => $a->id,
                    'kind' => $a->kind->value,
                    'assignee' => $a->assignee?->name,
                    'team' => $a->team?->name,
                    'assigned_by' => $a->assigner?->name,
                    'assigned_at' => $a->assigned_at->toIso8601String(),
                    'expires_at' => $a->expires_at?->toIso8601String(),
                    'original_expires_at' => $a->original_expires_at?->toIso8601String(),
                    'extensions' => (int) $a->extension_count,
                    'status' => $a->status->value,
                    'status_label' => $a->status->label(),
                    'ended_at' => $a->ended_at?->toIso8601String(),
                    'ended_by' => $a->endedBy?->name,
                    'end_reason' => $a->end_reason?->label(),
                ])->all() : null,
        ];
    }
}
