<?php

namespace App\Support\Leads;

use App\Enums\CustomFieldAccess;
use App\Enums\LeadVisibilityScope;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\User;
use App\Queries\VisibleLeadsQuery;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Which lead fields one user may see and change (decision L, §7 matrix, §8 telecaller_access).
 *
 *  - Identity (name, mobile, email): leads.update_identity. Others may request a correction.
 *  - General details (category, source, location): leads.update.
 *  - Status and temperature: leads.update, or the telecaller working the lead.
 *  - Custom fields: everyone with leads.update edits all of them. A telecaller working the
 *    lead edits only fields marked "edit" for telecallers. People whose only access is their
 *    own assignments (telecallers) never see fields marked "hidden".
 */
final class LeadFieldAccess
{
    /** @var Collection<int, CustomFieldDefinition>|null */
    private ?Collection $fields = null;

    public function __construct(private readonly VisibleLeadsQuery $visibleLeads) {}

    /**
     * Active lead custom fields this user may see (on any lead), in display order.
     *
     * @return Collection<int, CustomFieldDefinition>
     */
    public function visibleFields(User $user): Collection
    {
        $fields = $this->fields ??= CustomFieldDefinition::query()->where('entity', 'lead')->active()
            ->orderBy('sort_order')->orderBy('label')->get();

        if ($this->visibleLeads->scope($user) === LeadVisibilityScope::Own) {
            return $fields->filter(fn (CustomFieldDefinition $f) => $f->telecaller_access !== CustomFieldAccess::Hidden)->values();
        }

        return $fields;
    }

    /**
     * Custom fields this user may change on this lead.
     *
     * @return Collection<int, CustomFieldDefinition>
     */
    public function editableFields(User $user, Lead $lead): Collection
    {
        if (Gate::forUser($user)->allows('update', $lead)) {
            return $this->visibleFields($user);
        }

        if (Gate::forUser($user)->allows('updateWorkingDetails', $lead)) {
            return $this->visibleFields($user)
                ->filter(fn (CustomFieldDefinition $f) => $f->telecaller_access === CustomFieldAccess::Edit)->values();
        }

        return collect();
    }

    /**
     * What the user may change on this lead, for the UI and the update request.
     *
     * @return array{identity: bool, details: bool, status: bool, custom: list<string>, correction: bool, reviewCorrections: bool, delete: bool}
     */
    public function abilities(User $user, Lead $lead): array
    {
        $gate = Gate::forUser($user);

        return [
            'identity' => $gate->allows('updateIdentity', $lead),
            'details' => $gate->allows('update', $lead),
            'status' => $gate->allows('updateWorkingDetails', $lead),
            'custom' => $this->editableFields($user, $lead)->pluck('key')->values()->all(),
            'correction' => $gate->allows('requestCorrection', $lead),
            'reviewCorrections' => $gate->allows('reviewCorrections', $lead),
            'delete' => $gate->allows('delete', $lead),
        ];
    }

    /**
     * Fields a correction may be requested for: identity fields the user cannot edit, and
     * visible custom fields they cannot edit.
     *
     * @return list<array{value: string, label: string}>
     */
    public function correctableFields(User $user, Lead $lead): array
    {
        if (! Gate::forUser($user)->allows('requestCorrection', $lead)) {
            return [];
        }

        $options = [];
        if (! Gate::forUser($user)->allows('updateIdentity', $lead)) {
            $options = [
                ['value' => 'name', 'label' => __('Name')],
                ['value' => 'mobile', 'label' => __('Mobile')],
                ['value' => 'email', 'label' => __('Email')],
            ];
        }

        $editable = $this->editableFields($user, $lead)->pluck('key')->all();
        foreach ($this->visibleFields($user) as $field) {
            if (! in_array($field->key, $editable, true)) {
                $options[] = ['value' => 'custom:'.$field->key, 'label' => $field->label];
            }
        }

        return $options;
    }
}
