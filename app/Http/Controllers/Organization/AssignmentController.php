<?php

namespace App\Http\Controllers\Organization;

use App\Actions\Assignments\AssignLeads;
use App\Actions\Assignments\ExtendAssignment;
use App\Actions\Assignments\ReassignLead;
use App\Actions\Assignments\ReturnAllocation;
use App\Actions\Assignments\RevokeAssignment;
use App\Enums\AssignmentKind;
use App\Enums\LeadStage;
use App\Enums\LeadTemperature;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\Assignments\AssignLeadsRequest;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadAssignmentBatch;
use App\Models\LeadCategory;
use App\Models\LeadImport;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\User;
use App\Queries\VisibleLeadsQuery;
use App\Support\Assignments\AssignmentAuthority;
use App\Support\Assignments\AssignmentOrder;
use App\Support\Assignments\AssignmentPresenter;
use App\Support\Leads\LeadFieldAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Handing out leads (§5.5): the bulk assignment page, and the per-lead actions extend, revoke,
 * reassign and return-allocation. Every action re-checks AssignmentAuthority; a lead the user
 * cannot see answers 404.
 */
class AssignmentController extends Controller
{
    public function __construct(
        private readonly AssignmentAuthority $authority,
        private readonly AssignmentPresenter $presenter,
    ) {}

    public function index(Request $request, AssignLeads $assign, LeadFieldAccess $fields): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->authority->canAssignAnything($user), 403);

        $sources = array_values(array_filter([
            $this->authority->managesAll($user) ? AssignmentOrder::SOURCE_POOL : null,
            $this->authority->managesTeams($user) ? AssignmentOrder::SOURCE_ALLOCATION : null,
        ]));
        $source = in_array($request->query('source'), $sources, true) ? (string) $request->query('source') : $sources[0];
        $filters = (array) $request->query('filters', []);
        $filterable = $fields->visibleFields($user)->filter(fn (CustomFieldDefinition $f) => $f->is_filterable)->values();

        return Inertia::render('organization/assignments/index', [
            'source' => $source,
            'sources' => $sources,
            'filters' => (object) $filters,
            'available' => $assign->countAvailable($user, $source, $filters),
            'options' => $this->presenter->options($user),
            'filterOptions' => [
                'statuses' => LeadStatus::query()->where('stage', LeadStage::Open->value)->orderBy('sort_order')->get(['id', 'name']),
                'sources' => LeadSource::query()->orderBy('name')->get(['id', 'name']),
                'categories' => LeadCategory::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
                'imports' => $this->authority->managesAll($user)
                    ? LeadImport::query()->where('imported_count', '>', 0)->latest('id')->limit(20)->get(['id', 'original_filename', 'created_at'])
                        ->map(fn (LeadImport $i) => ['id' => $i->id, 'name' => $i->original_filename.' ('.$i->created_at?->format('d M Y').')'])
                    : [],
                'temperatures' => LeadTemperature::options(),
                'customFields' => $filterable->map(fn (CustomFieldDefinition $f) => [
                    'key' => $f->key, 'label' => $f->label, 'type' => $f->type->value,
                    'options' => collect($f->options ?? [])->reject(fn (array $o) => ! empty($o['archived']))
                        ->map(fn (array $o) => ['value' => (string) $o['key'], 'label' => (string) $o['label']])->values(),
                ])->values(),
            ],
            'batches' => LeadAssignmentBatch::query()
                ->when(! $this->authority->managesAll($user), fn ($q) => $q->where('created_by', $user->id))
                ->with('creator:id,name')->latest('id')->limit(15)->get()
                ->map(fn (LeadAssignmentBatch $b) => [
                    'id' => $b->id,
                    'method' => $b->method->label(),
                    'count' => $b->lead_count,
                    'days' => $b->duration_days,
                    'by' => $b->creator?->name,
                    'at' => $b->created_at?->toIso8601String(),
                ]),
        ]);
    }

    public function store(AssignLeadsRequest $request, AssignLeads $assign): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $order = $request->toOrder();
        $result = $assign->handle($user, $order);

        $people = count(array_filter($result->perRecipient));
        $verb = $order->kind === AssignmentKind::ManagerAllocation ? __('Allocated') : __('Assigned');
        $message = trans_choice(':verb :count lead to :people person.|:verb :count leads to :people people.', $result->assigned, [
            'verb' => $verb, 'people' => $people,
        ]);

        if ($result->assigned === 0) {
            return back()->with('warning', __('No leads were handed out: none of them is available any more.'));
        }

        $redirect = back()->with('success', $message);

        return $result->skipped() > 0
            ? $redirect->with('warning', trans_choice(':count lead was skipped: it was no longer available, or someone else took it first.|:count leads were skipped: they were no longer available, or someone else took them first.', $result->skipped()))
            : $redirect;
    }

    public function extend(Request $request, Lead $lead, ExtendAssignment $extend): RedirectResponse
    {
        abort_unless(Gate::allows('view', $lead), 404);
        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $extend->handle($user, $lead, (int) $data['days'], $data['reason']);

        return back()->with('success', __('Assignment extended.'));
    }

    public function revoke(Request $request, Lead $lead, RevokeAssignment $revoke): RedirectResponse
    {
        abort_unless(Gate::allows('view', $lead), 404);
        $data = $this->validateRevoke($request);

        /** @var User $user */
        $user = $request->user();
        $revoke->handle($user, $lead, $data['reason'], $data['destination']);

        // The manager may not see the lead any more (e.g. returned to the pool).
        return Gate::forUser($user)->allows('view', $lead->refresh())
            ? back()->with('success', __('Assignment revoked.'))
            : redirect()->route('leads.index')->with('success', __('Assignment revoked. The lead is back in the pool.'));
    }

    public function revokeMany(Request $request, RevokeAssignment $revoke, VisibleLeadsQuery $visibleLeads): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->authority->canAssignAnything($user), 403);
        $max = (int) config('crm.assignments.max_bulk_revoke');
        $data = $this->validateRevoke($request, [
            'lead_ids' => ['required', 'array', 'min:1', "max:{$max}"],
            'lead_ids.*' => ['integer'],
        ]);

        $leads = $visibleLeads->for($user)->whereIn('leads.id', $data['lead_ids'])->get();
        $done = 0;
        foreach ($leads as $lead) {
            try {
                $revoke->handle($user, $lead, $data['reason'], $data['destination']);
                $done++;
            } catch (ValidationException|AuthorizationException) {
                // Not assigned any more, or not under this manager's teams: counted as skipped.
            }
        }

        $skipped = count(array_unique($data['lead_ids'])) - $done;
        $redirect = back()->with('success', trans_choice('Revoked :count assignment.|Revoked :count assignments.', $done));

        return $skipped > 0
            ? $redirect->with('warning', trans_choice(':count lead was skipped: it has no active assignment you can revoke.|:count leads were skipped: they have no active assignment you can revoke.', $skipped))
            : $redirect;
    }

    public function reassign(Request $request, Lead $lead, ReassignLead $reassign): RedirectResponse
    {
        abort_unless(Gate::allows('view', $lead), 404);
        $data = $request->validate([
            'telecaller_id' => ['required', 'integer'],
            'days' => ['nullable', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $reassign->handle($user, $lead, (int) $data['telecaller_id'], isset($data['days']) ? (int) $data['days'] : null, $data['reason']);

        return back()->with('success', __('Lead reassigned.'));
    }

    public function returnAllocation(Request $request, Lead $lead, ReturnAllocation $return): RedirectResponse
    {
        abort_unless(Gate::allows('view', $lead), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        /** @var User $user */
        $user = $request->user();
        $return->handle($user, $lead, $data['reason']);

        return Gate::forUser($user)->allows('view', $lead->refresh())
            ? back()->with('success', __('The lead is back in the pool.'))
            : redirect()->route('leads.index')->with('success', __('The lead is back in the pool.'));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{reason: string, destination: string, lead_ids?: list<int>}
     */
    private function validateRevoke(Request $request, array $extra = []): array
    {
        /** @var array{reason: string, destination: string, lead_ids?: list<int>} */
        return $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'destination' => ['required', Rule::in(RevokeAssignment::DESTINATIONS)],
            ...$extra,
        ]);
    }
}
