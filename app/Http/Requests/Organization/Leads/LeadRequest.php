<?php

namespace App\Http\Requests\Organization\Leads;

use App\Actions\Leads\UpdateLead;
use App\Enums\LeadStage;
use App\Enums\LeadTemperature;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\User;
use App\Rules\TenantRule;
use App\Support\CustomFields\CustomFieldValueParser;
use App\Support\Leads\LeadFieldAccess;
use App\Support\Leads\LeadMobile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create (no {lead} in the route) or update a lead. On update only the fields the user may
 * change are validated and passed on; anything else in the request is ignored, so a crafted
 * request cannot change identity fields without leads.update_identity (decision L).
 */
class LeadRequest extends FormRequest
{
    /** @var array<string, mixed> */
    private array $parsedCustom = [];

    /** @var Collection<int, CustomFieldDefinition>|null */
    private ?Collection $editable = null;

    private function lead(): ?Lead
    {
        $lead = $this->route('lead');

        return $lead instanceof Lead ? $lead : null;
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = $this->user();

        return $user;
    }

    /**
     * Keys of the lead's own columns this user may set in this request.
     *
     * @return list<string>
     */
    public function allowedKeys(): array
    {
        $lead = $this->lead();
        if ($lead === null) {
            return [...UpdateLead::IDENTITY, ...UpdateLead::DETAILS, ...UpdateLead::WORKING];
        }

        $abilities = app(LeadFieldAccess::class)->abilities($this->actor(), $lead);

        return array_merge(
            $abilities['identity'] ? UpdateLead::IDENTITY : [],
            $abilities['details'] ? UpdateLead::DETAILS : [],
            $abilities['status'] ? UpdateLead::WORKING : [],
        );
    }

    /**
     * A lead the user cannot see answers 404 before validation runs, so error messages
     * cannot reveal anything about it.
     */
    public function authorize(): bool
    {
        $lead = $this->lead();
        abort_if($lead !== null && Gate::denies('view', $lead), 404);

        return true;
    }

    /** @return Collection<int, CustomFieldDefinition> */
    public function editableFields(): Collection
    {
        if ($this->editable !== null) {
            return $this->editable;
        }

        $access = app(LeadFieldAccess::class);
        $lead = $this->lead();

        return $this->editable = $lead === null ? $access->visibleFields($this->actor()) : $access->editableFields($this->actor(), $lead);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->lead() === null;
        $required = $creating ? 'required' : 'sometimes';

        $rules = [
            'name' => [$required, 'string', 'max:150'],
            'mobile' => [$required, 'string', 'max:40'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'location' => ['sometimes', 'nullable', 'string', 'max:191'],
            'lead_source_id' => [$required, 'integer', TenantRule::exists('lead_sources')->where('is_active', true)],
            'lead_category_id' => ['sometimes', 'nullable', 'integer', TenantRule::exists('lead_categories')->where('is_active', true)],
            'lead_status_id' => [$required, 'integer', $creating
                ? TenantRule::exists('lead_statuses')->where('is_active', true)->where('stage', LeadStage::Open->value)
                : TenantRule::exists('lead_statuses')->where('is_active', true)],
            'temperature' => ['sometimes', 'nullable', Rule::enum(LeadTemperature::class)],
            'custom' => ['sometimes', 'array'],
        ];

        return array_intersect_key($rules, array_flip([...$this->allowedKeys(), 'custom']));
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $input = (array) $this->input('custom', []);
            $creating = $this->lead() === null;
            $parser = app(CustomFieldValueParser::class);
            $country = app(LeadMobile::class)->defaultCountry();

            foreach ($this->editableFields() as $field) {
                if (! $creating && ! array_key_exists($field->key, $input)) {
                    continue;
                }

                $raw = $input[$field->key] ?? null;
                if (CustomFieldValueParser::isEmpty($raw)) {
                    if ($field->is_required) {
                        $validator->errors()->add('custom.'.$field->key, __(':field is required.', ['field' => $field->label]));
                    }
                    $this->parsedCustom[$field->key] = null;

                    continue;
                }

                [$value, $error] = $parser->parse($field, $raw, $country);
                if ($error !== null) {
                    $validator->errors()->add('custom.'.$field->key, $field->label.': '.$error);
                } else {
                    $this->parsedCustom[$field->key] = $value;
                }
            }
        }];
    }

    /**
     * Validated lead columns, limited to what the user may change.
     *
     * @return array<string, mixed>
     */
    public function leadData(): array
    {
        return array_intersect_key($this->safe()->except('custom'), array_flip($this->allowedKeys()));
    }

    /**
     * Parsed custom values (null = clear), editable fields only.
     *
     * @return array<string, mixed>
     */
    public function customValues(): array
    {
        return $this->parsedCustom;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['lead_source_id' => 'source', 'lead_category_id' => 'category', 'lead_status_id' => 'status'];
    }
}
