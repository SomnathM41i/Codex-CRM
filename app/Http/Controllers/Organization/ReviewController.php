<?php

namespace App\Http\Controllers\Organization;

use App\Actions\Assignments\AssignLeads;
use App\Actions\Reviews\HoldReview;
use App\Actions\Reviews\ReassignFromReview;
use App\Actions\Reviews\ReopenLead;
use App\Actions\Reviews\ReturnReviewToPool;
use App\Enums\AssignmentBatchMethod;
use App\Enums\AssignmentKind;
use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadReview;
use App\Models\Team;
use App\Models\User;
use App\Notifications\LeadsAssigned;
use App\Support\Assignments\AssignmentAuthority;
use App\Support\Assignments\AssignmentOrder;
use App\Support\Assignments\AssignmentPresenter;
use App\Support\Notifications\Notify;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The review queue (§5.5): leads whose assignment expired, was revoked or whose telecaller
 * was deactivated, plus reopened leads. Managers see their teams' reviews; the Client Admin
 * sees all, including reviews without a team. Every decision re-checks AssignmentAuthority.
 */
class ReviewController extends Controller
{
    public const ACTIONS = ['reassign', 'hold', 'release', 'pool'];

    public function __construct(private readonly AssignmentAuthority $authority) {}

    public function index(Request $request, AssignmentPresenter $presenter): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->authority->canReviewAnything($user), 403);

        $status = $request->query('status') === ReviewStatus::OnHold->value ? ReviewStatus::OnHold : ReviewStatus::Pending;
        $teams = $this->authority->reviewsAll($user)
            ? Team::query()->orderBy('name')->get(['id', 'name'])
            : Team::query()->whereIn('id', $user->managedTeamIds())->orderBy('name')->get(['id', 'name']);
        $team = (string) $request->query('team', '');

        $base = fn () => $this->authority->reviews($user)
            ->when($team === 'none' && $this->authority->reviewsAll($user), fn ($q) => $q->whereNull('lead_reviews.team_id'))
            ->when(ctype_digit($team), fn ($q) => $q->where('lead_reviews.team_id', (int) $team));

        $reviews = $base()->where('lead_reviews.status', $status->value)
            ->with(['lead:id,name,mobile_e164,lead_status_id,held_by', 'lead.status:id,name,color,stage', 'lead.heldBy:id,name',
                'previousUser:id,name', 'team:id,name', 'decider:id,name', 'assignment:id,expires_at,ended_at'])
            ->orderBy('lead_reviews.created_at')->orderBy('lead_reviews.id')
            ->paginate(50)->withQueryString()
            ->through(fn (LeadReview $r) => [
                'id' => $r->id,
                'lead' => [
                    'id' => $r->lead_id,
                    'name' => $r->lead?->name,
                    'mobile' => $r->lead?->mobile_e164,
                    'status' => $r->lead?->status === null ? null : ['name' => $r->lead->status->name, 'color' => $r->lead->status->color, 'stage' => $r->lead->status->stage->value],
                ],
                'trigger' => $r->trigger->value,
                'trigger_label' => $r->trigger->label(),
                'team' => $r->team?->name,
                'previous_user' => $r->previousUser?->name,
                'since' => $r->created_at?->toIso8601String(),
                'held_by' => $r->lead?->heldBy?->name,
                'reason' => $r->decision_reason,
            ]);

        return Inertia::render('organization/reviews/index', [
            'reviews' => $reviews,
            'status' => $status->value,
            'counts' => [
                'pending' => $base()->where('lead_reviews.status', ReviewStatus::Pending->value)->count(),
                'on_hold' => $base()->where('lead_reviews.status', ReviewStatus::OnHold->value)->count(),
            ],
            'teams' => $teams,
            'team' => $team,
            'adminQueue' => $this->authority->reviewsAll($user),
            'options' => $presenter->options($user),
        ]);
    }

    /**
     * One decision for one or many reviews. Each review is decided in its own transaction;
     * reviews someone else decided first, or outside the user's teams, are skipped.
     */
    public function decide(Request $request, AssignLeads $assign, ReassignFromReview $reassign, HoldReview $hold, ReturnReviewToPool $pool): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->authority->canReviewAnything($user), 403);
        $max = (int) config('crm.assignments.max_bulk_revoke');

        $data = $request->validate([
            'review_ids' => ['required', 'array', 'min:1', "max:{$max}"],
            'review_ids.*' => ['integer'],
            'action' => ['required', Rule::in(self::ACTIONS)],
            'recipients' => ['array'],
            'recipients.*' => ['integer'],
            'team_id' => ['nullable', 'integer'],
            'days' => ['nullable', 'integer', 'min:1'],
            'reason' => [Rule::requiredIf($request->input('action') === 'hold'), 'nullable', 'string', 'min:3', 'max:500'],
        ]);

        $rotation = [];
        if ($data['action'] === 'reassign') {
            $rotation = $assign->recipients($user, new AssignmentOrder(
                kind: AssignmentKind::Telecaller,
                source: AssignmentOrder::SOURCE_POOL,
                method: AssignmentBatchMethod::Selection,
                recipientIds: array_map('intval', $data['recipients'] ?? []),
                rotationTeamId: isset($data['team_id']) ? (int) $data['team_id'] : null,
            ));
        }

        $reviews = $this->authority->reviews($user)->whereIn('lead_reviews.id', $data['review_ids'])->orderBy('lead_reviews.id')->get();
        $done = 0;
        $last = null;
        $given = [];
        foreach ($reviews as $review) {
            try {
                match ($data['action']) {
                    'reassign' => $given[] = (int) $reassign->handle($user, $review, ($last = $rotation[$done % count($rotation)])['id'], $data['days'] ?? null, $data['reason'] ?? null)->assignee_id,
                    'hold' => $hold->hold($user, $review, (string) $data['reason']),
                    'release' => $hold->release($user, $review),
                    'pool' => $pool->handle($user, $review, $data['reason'] ?? null),
                    default => throw new \LogicException('Unknown review action.'), // validated above
                };
                $done++;
            } catch (ValidationException $e) {
                // A wrong number of days or recipient is the user's to fix: report it.
                if (array_intersect(array_keys($e->errors()), ['days', 'telecaller_id']) !== []) {
                    throw $e;
                }
            } catch (AuthorizationException) {
                // Decided by someone else in the meantime, or not this user's team: skipped.
            }
        }

        // One notification per telecaller for the whole decision, not one per lead.
        foreach (array_count_values($given) as $assigneeId => $count) {
            Notify::users((int) $assigneeId, new LeadsAssigned((int) $user->organization_id, $count, AssignmentKind::Telecaller->value, $user->name, isset($data['days']) ? (int) $data['days'] : null));
        }

        if ($last !== null && isset($data['team_id'])) {
            Team::query()->whereKey((int) $data['team_id'])->update(['rr_last_user_id' => $last['id']]);
        }

        $skipped = count(array_unique($data['review_ids'])) - $done;
        $verbs = ['reassign' => 'Reassigned', 'hold' => 'Put on hold', 'release' => 'Released', 'pool' => 'Returned to the pool'];
        $redirect = back()->with('success', trans_choice(':verb :count lead.|:verb :count leads.', $done, ['verb' => __($verbs[$data['action']])]));

        return $skipped > 0
            ? $redirect->with('warning', trans_choice(':count lead was skipped: someone already decided it, or it is not in your queue.|:count leads were skipped: someone already decided them, or they are not in your queue.', $skipped))
            : $redirect;
    }

    public function reopen(Request $request, Lead $lead, ReopenLead $reopen): RedirectResponse
    {
        abort_unless(Gate::allows('view', $lead), 404);
        $data = $request->validate([
            'lead_status_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $reopen->handle($user, $lead, (int) $data['lead_status_id'], $data['reason']);

        return back()->with('success', __('Lead reopened. It is on hold in your review queue until you assign it.'));
    }
}
