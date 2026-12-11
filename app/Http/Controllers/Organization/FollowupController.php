<?php

namespace App\Http\Controllers\Organization;

use App\Actions\Followups\CloseFollowup;
use App\Actions\Followups\ScheduleFollowup;
use App\Enums\FollowupStatus;
use App\Enums\LeadVisibilityScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\Communications\FollowupRequest;
use App\Models\Lead;
use App\Models\LeadFollowup;
use App\Models\User;
use App\Queries\VisibleLeadsQuery;
use App\Support\Assignments\AssignmentAuthority;
use App\Support\Communications\CommunicationPresenter;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Follow-ups (§5.12): the "My follow-ups" work list plus schedule / complete / cancel /
 * reschedule. Only follow-ups on leads the user can see are ever listed; "parked" lists the
 * follow-ups on leads waiting in this reviewer's queue.
 */
class FollowupController extends Controller
{
    public const TABS = ['overdue', 'today', 'upcoming', 'parked'];

    public function index(Request $request, VisibleLeadsQuery $visibleLeads, AssignmentAuthority $authority): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(Gate::allows('viewAny', Lead::class), 403);
        $canSeeOthers = $visibleLeads->scope($user) !== LeadVisibilityScope::Own;
        $canSeeParked = $authority->canReviewAnything($user);

        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'overdue';
        if ($tab === 'parked' && ! $canSeeParked) {
            $tab = 'overdue';
        }
        $who = $canSeeOthers && $request->query('who') === 'all' ? 'all' : 'mine';

        [$startOfDay, $endOfDay] = CommunicationPresenter::todayBounds($user->organization->timezone ?? null);
        $now = now();

        $query = fn (string $tab) => $this->listQuery($user, $visibleLeads, $authority, $tab, $who, $now, $endOfDay);

        $counts = [];
        foreach (self::TABS as $name) {
            if ($name !== 'parked' || $canSeeParked) {
                $counts[$name] = $query($name)->count();
            }
        }

        $followups = $query($tab)->with(['lead:id,name,mobile_e164,assignment_state,closed_at', 'assignee:id,name', 'creator:id,name'])
            // The tab was just counted above: reuse it instead of a second count(*) of the same query.
            ->orderBy('scheduled_at')->paginate(25, total: $counts[$tab] ?? null)->withQueryString()
            ->through(fn (LeadFollowup $f) => [
                ...CommunicationPresenter::followup($f),
                'lead' => ['id' => $f->lead?->id, 'name' => $f->lead?->name, 'mobile' => $f->lead?->mobile_e164, 'state' => $f->lead?->assignment_state->label()],
                'can_act' => $f->lead !== null && Gate::forUser($user)->allows('logCommunication', $f->lead),
            ]);

        return Inertia::render('organization/followups/index', [
            'followups' => $followups,
            'tab' => $tab,
            'who' => $who,
            'counts' => $counts,
            'canSeeOthers' => $canSeeOthers,
            'canSeeParked' => $canSeeParked,
            'today' => $startOfDay->toIso8601String(),
        ]);
    }

    public function store(FollowupRequest $request, Lead $lead, ScheduleFollowup $action): RedirectResponse
    {
        $action->handle($this->actor($request), $lead, $request->scheduledAt(), $request->notes());

        return back()->with('success', __('Follow-up scheduled.'));
    }

    public function complete(FollowupRequest $request, LeadFollowup $followup, CloseFollowup $action): RedirectResponse
    {
        $action->complete($this->actor($request), $followup, $request->notes());

        return back()->with('success', __('Follow-up completed.'));
    }

    public function cancel(FollowupRequest $request, LeadFollowup $followup, CloseFollowup $action): RedirectResponse
    {
        $action->cancel($this->actor($request), $followup, $request->reason());

        return back()->with('success', __('Follow-up cancelled.'));
    }

    public function reschedule(FollowupRequest $request, LeadFollowup $followup, CloseFollowup $action): RedirectResponse
    {
        $action->reschedule($this->actor($request), $followup, $request->scheduledAt(), $request->notes());

        return back()->with('success', __('Follow-up rescheduled.'));
    }

    /**
     * Pending follow-ups for one tab. Every tab is limited to leads the user can see; "parked"
     * also to leads waiting in this user's review queue.
     *
     * @return Builder<LeadFollowup>
     */
    private function listQuery(User $user, VisibleLeadsQuery $visibleLeads, AssignmentAuthority $authority, string $tab, string $who, CarbonInterface $now, CarbonInterface $endOfDay): Builder
    {
        $query = LeadFollowup::query()->where('lead_followups.status', FollowupStatus::Pending->value)
            ->whereIn('lead_followups.lead_id', $visibleLeads->for($user)->select('leads.id'));

        if ($tab === 'parked') {
            return $query->whereIn('lead_followups.lead_id', $authority->reviews($user)->select('lead_reviews.lead_id'));
        }
        if ($who === 'mine') {
            $query->where('lead_followups.assigned_to', $user->id);
        }

        return match ($tab) {
            'overdue' => $query->where('scheduled_at', '<', $now),
            'today' => $query->where('scheduled_at', '>=', $now)->where('scheduled_at', '<=', $endOfDay),
            default => $query->where('scheduled_at', '>', $endOfDay),
        };
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
