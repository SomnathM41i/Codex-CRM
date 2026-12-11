<?php

namespace App\Http\Controllers\Organization;

use App\Actions\Corrections\RequestCorrection;
use App\Actions\Corrections\ReviewCorrection;
use App\Enums\CorrectionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\Leads\CorrectionRequestRequest;
use App\Http\Requests\Organization\Leads\ReviewCorrectionRequest;
use App\Models\Lead;
use App\Models\LeadCorrectionRequest;
use App\Models\User;
use App\Queries\VisibleLeadsQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Correction requests (decision L): telecallers propose, reviewers decide. Reviewers only see
 * requests on leads they can see (a manager: their teams' leads).
 */
class CorrectionController extends Controller
{
    public function index(Request $request, VisibleLeadsQuery $visibleLeads): Response
    {
        /** @var User $user */
        $user = $request->user();
        $status = CorrectionStatus::tryFrom((string) $request->query('status')) ?? CorrectionStatus::Pending;

        $requests = LeadCorrectionRequest::query()
            ->whereIn('lead_id', $visibleLeads->for($user)->select('leads.id'))
            ->where('status', $status->value)
            ->with(['lead:id,name,mobile_e164', 'requester:id,name', 'reviewer:id,name'])
            ->orderBy($status === CorrectionStatus::Pending ? 'created_at' : 'reviewed_at', $status === CorrectionStatus::Pending ? 'asc' : 'desc')
            ->paginate(25)->withQueryString()
            ->through(fn (LeadCorrectionRequest $c) => [
                'id' => $c->id,
                'lead' => ['id' => $c->lead_id, 'name' => $c->lead?->name, 'mobile' => $c->lead?->mobile_e164],
                'field' => RequestCorrection::label($c->field),
                'current' => $c->current_value,
                'proposed' => $c->proposed_value,
                'reason' => $c->reason,
                'status' => $c->status->value,
                'requested_by' => $c->requester?->name,
                'reviewed_by' => $c->reviewer?->name,
                'review_note' => $c->review_note,
                'created_at' => $c->created_at?->toIso8601String(),
                'reviewed_at' => $c->reviewed_at?->toIso8601String(),
                'can_review' => $c->status === CorrectionStatus::Pending && (int) $c->requested_by !== (int) $user->id,
            ]);

        return Inertia::render('organization/corrections/index', [
            'requests' => $requests,
            'status' => $status->value,
            'statuses' => CorrectionStatus::options(),
        ]);
    }

    public function store(CorrectionRequestRequest $request, Lead $lead, RequestCorrection $correction): RedirectResponse
    {
        abort_unless(Gate::allows('view', $lead), 404);
        abort_unless(Gate::allows('requestCorrection', $lead), 403);

        /** @var User $user */
        $user = $request->user();
        $correction->handle($user, $lead, (string) $request->validated('field'), (string) $request->validated('proposed_value'), (string) $request->validated('reason'));

        return back()->with('success', __('Correction sent for review.'));
    }

    public function review(ReviewCorrectionRequest $request, LeadCorrectionRequest $correction, ReviewCorrection $review): RedirectResponse
    {
        $lead = Lead::query()->findOrFail($correction->lead_id);
        abort_unless(Gate::allows('view', $lead), 404);
        abort_unless(Gate::allows('reviewCorrections', $lead), 403);

        /** @var User $user */
        $user = $request->user();
        $approve = $request->validated('decision') === 'approve';
        $review->handle($user, $correction, $approve, $request->validated('review_note'));

        return back()->with('success', $approve ? __('Correction approved and applied.') : __('Correction rejected.'));
    }
}
