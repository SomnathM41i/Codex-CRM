<?php

namespace App\Http\Requests\Organization\Assignments;

use App\Enums\AssignmentBatchMethod;
use App\Enums\AssignmentKind;
use App\Support\Assignments\AssignmentOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One assign / allocate / distribute action. Only the shape is checked here; who may do what,
 * to whom and with which leads is decided by AssignLeads against AssignmentAuthority.
 */
class AssignLeadsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $max = (int) config('crm.assignments.max_leads_per_action');

        return [
            'kind' => ['required', Rule::in([AssignmentKind::Telecaller->value, AssignmentKind::ManagerAllocation->value])],
            'source' => ['required', Rule::in([AssignmentOrder::SOURCE_POOL, AssignmentOrder::SOURCE_ALLOCATION])],
            'mode' => ['required', Rule::in(['selection', 'quantity'])],
            'lead_ids' => ['required_if:mode,selection', 'array', "max:{$max}"],
            'lead_ids.*' => ['integer'],
            'per_person' => ['required_if:mode,quantity', 'nullable', 'integer', 'min:1', "max:{$max}"],
            'recipients' => ['array'],
            'recipients.*' => ['integer'],
            'team_id' => ['nullable', 'integer'],
            'days' => ['nullable', 'integer', 'min:1'],
            'filters' => ['sometimes', 'array'],
            'manual' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'lead_ids.required_if' => __('Choose at least one lead.'),
            'per_person.required_if' => __('Enter how many leads each person gets.'),
        ];
    }

    public function toOrder(): AssignmentOrder
    {
        $kind = AssignmentKind::from((string) $this->validated('kind'));
        $selection = $this->validated('mode') === 'selection';
        $teamId = $this->validated('team_id') === null ? null : (int) $this->validated('team_id');
        $leadIds = $selection ? array_values(array_map('intval', (array) $this->validated('lead_ids', []))) : null;

        $single = $leadIds !== null && count($leadIds) === 1;

        $method = match (true) {
            $kind === AssignmentKind::ManagerAllocation => AssignmentBatchMethod::Allocation,
            $teamId !== null => AssignmentBatchMethod::RoundRobin,
            ! $selection => AssignmentBatchMethod::Quantity,
            $this->boolean('manual') && $single => AssignmentBatchMethod::Manual,
            default => AssignmentBatchMethod::Selection,
        };

        return new AssignmentOrder(
            kind: $kind,
            source: (string) $this->validated('source'),
            method: $method,
            recipientIds: array_values(array_map('intval', (array) $this->validated('recipients', []))),
            rotationTeamId: $teamId,
            leadIds: $leadIds,
            perRecipient: $selection ? null : (int) $this->validated('per_person'),
            filters: $selection ? [] : (array) $this->validated('filters', []),
            days: $this->validated('days') === null ? null : (int) $this->validated('days'),
        );
    }
}
