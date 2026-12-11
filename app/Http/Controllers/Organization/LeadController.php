<?php

namespace App\Http\Controllers\Organization;

use App\Actions\Corrections\RequestCorrection;
use App\Actions\Leads\CreateLead;
use App\Actions\Leads\DeleteLead;
use App\Actions\Leads\UpdateLead;
use App\Enums\AssignmentStatus;
use App\Enums\CorrectionStatus;
use App\Enums\LeadAssignmentState;
use App\Enums\LeadStage;
use App\Enums\LeadTemperature;
use App\Enums\LeadVisibilityScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\Leads\LeadRequest;
use App\Http\Requests\ReasonRequest;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadCategory;
use App\Models\LeadCorrectionRequest;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\User;
use App\Queries\LeadListQuery;
use App\Queries\LeadTimelineQuery;
use App\Queries\VisibleLeadsQuery;
use App\Support\Assignments\AssignmentPresenter;
use App\Support\Communications\CommunicationPresenter;
use App\Support\CustomFields\LeadCustomValues;
use App\Support\Exports\ExportAccess;
use App\Support\Leads\LeadFieldAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Leads. Which leads a user reaches is decided only by VisibleLeadsQuery (through LeadPolicy);
 * a lead the user cannot see answers 404, so lead ids cannot be probed.
 */
class LeadController extends Controller
{
    public function __construct(
        private readonly LeadFieldAccess $access,
        private readonly AssignmentPresenter $assignments,
        private readonly CommunicationPresenter $communications,
    ) {}

    public function index(Request $request, LeadListQuery $list, VisibleLeadsQuery $visibleLeads, ExportAccess $exports): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filterable = $this->access->visibleFields($user)->filter(fn (CustomFieldDefinition $f) => $f->is_filterable)->values();

        $perPage = in_array((int) $request->query('per_page'), LeadListQuery::PER_PAGE, true) ? (int) $request->query('per_page') : LeadListQuery::PER_PAGE[0];

        $leads = $list->build($user, $request->query(), $filterable)
            ->with(['status:id,name,color,stage', 'source:id,name', 'category:id,name,color', 'currentAssignment:id,assignee_id,expires_at,kind', 'currentAssignment.assignee:id,name'])
            ->paginate($perPage)->withQueryString()
            ->through(fn (Lead $lead) => [
                'id' => $lead->id,
                'name' => $lead->name,
                'mobile' => $lead->mobile_e164,
                'email' => $lead->email,
                'location' => $lead->location,
                'status' => $lead->status === null ? null : ['name' => $lead->status->name, 'color' => $lead->status->color, 'stage' => $lead->status->stage->value],
                'temperature' => $lead->temperature?->value,
                'category' => $lead->category?->name,
                'source' => $lead->source?->name,
                'state' => $lead->assignment_state->value,
                'assignee' => $lead->currentAssignment?->assignee?->name,
                'expires_at' => $lead->currentAssignment?->expires_at?->toIso8601String(),
                'created_at' => $lead->created_at?->toIso8601String(),
            ]);

        return Inertia::render('organization/leads/index', [
            'leads' => $leads,
            'filters' => (object) $request->query(),
            'options' => [
                ...$this->options(),
                'customFields' => $filterable->map(fn (CustomFieldDefinition $f) => $this->fieldForUi($f))->values(),
                'holders' => $this->holders($user, $visibleLeads),
            ],
            'canCreate' => Gate::allows('create', Lead::class),
            'assign' => $this->assignments->options($user),
            'export' => $exports->scope($user)?->value,
        ]);
    }

    public function create(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('organization/leads/form', [
            'lead' => null,
            'options' => $this->options(onlyActive: true),
            'customFields' => $this->access->visibleFields($user)->map(fn (CustomFieldDefinition $f) => $this->fieldForUi($f))->values(),
            'abilities' => ['identity' => true, 'details' => true, 'status' => true],
            'defaultStatusId' => LeadStatus::query()->where('is_default', true)->value('id'),
            'defaultSourceId' => LeadSource::query()->where('slug', LeadSource::MANUAL_ENTRY)->value('id'),
        ]);
    }

    public function store(LeadRequest $request, CreateLead $create): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $lead = $create->handle($user, $request->leadData(), $request->customValues(), $request->editableFields());

        return redirect()->route('leads.show', $lead)->with('success', __('Lead created.'));
    }

    public function show(Request $request, Lead $lead, LeadTimelineQuery $timeline, LeadCustomValues $values): Response
    {
        abort_unless(Gate::allows('view', $lead), 404);

        /** @var User $user */
        $user = $request->user();
        $lead->load(['status:id,name,color,stage', 'source:id,name', 'category:id,name,color', 'import:id,original_filename', 'creator:id,name',
            'currentAssignment:id,assignee_id,team_id,kind,expires_at,status', 'currentAssignment.assignee:id,name', 'currentAssignment.team:id,name']);

        $stored = $values->of($lead);
        $abilities = $this->access->abilities($user, $lead);

        $corrections = LeadCorrectionRequest::query()->where('lead_id', $lead->id)
            ->with(['requester:id,name', 'reviewer:id,name'])->latest('id')->limit(20)->get()
            ->map(fn (LeadCorrectionRequest $c) => [
                'id' => $c->id,
                'field' => RequestCorrection::label($c->field),
                'current' => $c->current_value,
                'proposed' => $c->proposed_value,
                'reason' => $c->reason,
                'status' => $c->status->value,
                'requested_by' => $c->requester?->name,
                'reviewed_by' => $c->reviewer?->name,
                'review_note' => $c->review_note,
                'created_at' => $c->created_at?->toIso8601String(),
                'can_review' => $abilities['reviewCorrections'] && $c->status === CorrectionStatus::Pending && (int) $c->requested_by !== (int) $user->id,
            ]);

        return Inertia::render('organization/leads/show', [
            'lead' => [
                ...$this->summary($lead),
                'custom' => $this->access->visibleFields($user)->map(fn (CustomFieldDefinition $field) => [
                    'key' => $field->key,
                    'label' => $field->label,
                    'value' => LeadCustomValues::display($field, LeadCustomValues::raw($field, $stored->get($field->id))),
                ])->values(),
            ],
            'abilities' => $abilities,
            'timeline' => $timeline->for($user, $lead),
            'timelineRestricted' => $timeline->isRestricted($user, $lead),
            'corrections' => $corrections,
            'correctableFields' => $this->access->correctableFields($user, $lead),
            'options' => $abilities['status'] ? $this->options(onlyActive: true) : null,
            'assignment' => $this->assignments->forLead($user, $lead),
            'communications' => $this->communications->forLead($user, $lead),
        ]);
    }

    public function edit(Request $request, Lead $lead, LeadCustomValues $values): Response
    {
        abort_unless(Gate::allows('view', $lead), 404);
        /** @var User $user */
        $user = $request->user();
        $abilities = $this->access->abilities($user, $lead);
        abort_unless($abilities['identity'] || $abilities['status'], 403);

        $stored = $values->of($lead);
        $editable = $this->access->editableFields($user, $lead);

        return Inertia::render('organization/leads/form', [
            'lead' => [
                ...$this->summary($lead->load(['status:id,name,color,stage'])),
                'lead_status_id' => $lead->lead_status_id,
                'lead_source_id' => $lead->lead_source_id,
                'lead_category_id' => $lead->lead_category_id,
                'mobile_raw' => $lead->mobile_raw,
                'custom' => (object) $editable->mapWithKeys(fn (CustomFieldDefinition $f) => [$f->key => LeadCustomValues::raw($f, $stored->get($f->id))])->all(),
            ],
            'options' => $this->options(onlyActive: true, includeIds: [$lead->lead_status_id, $lead->lead_source_id, $lead->lead_category_id]),
            'customFields' => $editable->map(fn (CustomFieldDefinition $f) => $this->fieldForUi($f))->values(),
            'abilities' => $abilities,
        ]);
    }

    public function update(LeadRequest $request, Lead $lead, UpdateLead $update): RedirectResponse
    {
        abort_unless(Gate::allows('view', $lead), 404);
        abort_unless(Gate::allows('updateWorkingDetails', $lead) || Gate::allows('updateIdentity', $lead), 403);

        /** @var User $user */
        $user = $request->user();
        $changes = $update->handle($user, $lead, $request->leadData(), $request->customValues(), $request->editableFields());

        $message = $changes === 0 ? __('Nothing to save: no changes.') : __('Lead saved.');

        // Converting or losing a lead ends the telecaller's access to it: check again on fresh data.
        if (Gate::forUser($user)->denies('view', $lead->refresh())) {
            return redirect()->route('leads.index')->with('success', __('Lead saved and closed. It has left your work list.'));
        }

        return redirect()->route('leads.show', $lead)->with('success', $message);
    }

    public function destroy(ReasonRequest $request, Lead $lead, DeleteLead $delete): RedirectResponse
    {
        abort_unless(Gate::allows('view', $lead), 404);
        abort_unless(Gate::allows('delete', $lead), 403);

        /** @var User $user */
        $user = $request->user();
        $delete->handle($user, $lead, (string) $request->validated('reason'));

        return redirect()->route('leads.index')->with('success', __('Lead deleted. Its history is kept and its mobile number still counts as a duplicate.'));
    }

    /**
     * People who currently hold leads this user can see, for the "assigned to" filter.
     * Telecallers only ever see their own leads, so they get no list.
     *
     * @return list<array{value: string, label: string}>
     */
    private function holders(User $user, VisibleLeadsQuery $visibleLeads): array
    {
        if ($visibleLeads->scope($user) === LeadVisibilityScope::Own) {
            return [];
        }

        return User::query()
            ->whereIn('id', fn ($q) => $q->select('assignee_id')->from('lead_assignments')
                ->where('organization_id', $user->organization_id)
                ->where('status', AssignmentStatus::Active->value)
                ->whereIn('id', $visibleLeads->for($user)->whereNotNull('leads.current_assignment_id')->select('leads.current_assignment_id')))
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $u) => ['value' => (string) $u->id, 'label' => $u->name])->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Lead $lead): array
    {
        $assignment = $lead->relationLoaded('currentAssignment') ? $lead->currentAssignment : null;

        return [
            'id' => $lead->id,
            'name' => $lead->name,
            'mobile' => $lead->mobile_e164,
            'email' => $lead->email,
            'location' => $lead->location,
            'status' => $lead->status === null ? null : ['id' => $lead->status->id, 'name' => $lead->status->name, 'color' => $lead->status->color, 'stage' => $lead->status->stage->value],
            'temperature' => $lead->temperature?->value,
            'category' => $lead->relationLoaded('category') ? $lead->category?->name : null,
            'source' => $lead->relationLoaded('source') ? $lead->source?->name : null,
            'state' => $lead->assignment_state->value,
            'state_label' => $lead->assignment_state->label(),
            'assignment' => $assignment === null ? null : [
                'assignee' => $assignment->assignee?->name,
                'team' => $assignment->team?->name,
                'kind' => $assignment->kind->value,
                'expires_at' => $assignment->expires_at?->toIso8601String(),
            ],
            'origin' => $lead->relationLoaded('import') && $lead->lead_import_id !== null
                ? ['type' => 'import', 'import_id' => $lead->lead_import_id, 'file' => Gate::any(['imports.view', 'imports.create']) ? $lead->import?->original_filename : null]
                : ['type' => 'manual', 'by' => $lead->relationLoaded('creator') ? $lead->creator?->name : null],
            'created_at' => $lead->created_at?->toIso8601String(),
            'closed_at' => $lead->closed_at?->toIso8601String(),
            'closed_reason' => $lead->closed_reason,
            'last_contacted_at' => $lead->last_contacted_at?->toIso8601String(),
            'next_followup_at' => $lead->next_followup_at?->toIso8601String(),
        ];
    }

    /**
     * @param  list<int|null>  $includeIds  inactive values the lead currently uses stay selectable
     * @return array<string, mixed>
     */
    private function options(bool $onlyActive = false, array $includeIds = []): array
    {
        $ids = array_filter($includeIds);
        $active = fn ($query) => $query->when($onlyActive, fn ($q) => $q->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $ids)));

        return [
            'statuses' => $active(LeadStatus::query())->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'color', 'stage', 'is_active'])
                ->map(fn (LeadStatus $s) => ['id' => $s->id, 'name' => $s->name, 'color' => $s->color, 'stage' => $s->stage->value]),
            'sources' => $active(LeadSource::query())->orderBy('name')->get(['id', 'name']),
            'categories' => $active(LeadCategory::query())->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'color']),
            'temperatures' => LeadTemperature::options(),
            'stages' => LeadStage::options(),
            'states' => LeadAssignmentState::options(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fieldForUi(CustomFieldDefinition $field): array
    {
        return [
            'key' => $field->key,
            'label' => $field->label,
            'type' => $field->type->value,
            'required' => $field->is_required,
            'options' => $field->type->hasOptions()
                ? collect($field->options ?? [])->reject(fn (array $o) => ! empty($o['archived']))->map(fn (array $o) => ['value' => (string) $o['key'], 'label' => (string) $o['label']])->values()
                : [],
            'validation' => $field->validation ?? (object) [],
        ];
    }
}
