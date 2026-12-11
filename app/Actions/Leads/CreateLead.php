<?php

namespace App\Actions\Leads;

use App\Enums\LeadActivityType;
use App\Enums\LeadAssignmentState;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\Audit\AuditLogger;
use App\Support\CustomFields\LeadCustomValues;
use App\Support\Leads\LeadMobile;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A lead typed in by hand. It starts in the pool (available), like imported leads.
 * Input is validated by LeadRequest; custom values arrive already parsed.
 */
final class CreateLead
{
    public function __construct(
        private readonly LeadMobile $mobile,
        private readonly LeadCustomValues $customValues,
        private readonly LeadActivityRecorder $activity,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated
     * @param  array<string, mixed>  $custom  key => parsed value (null = empty)
     * @param  Collection<int, CustomFieldDefinition>  $fields
     */
    public function handle(User $actor, array $data, array $custom, Collection $fields): Lead
    {
        $phone = $this->mobile->normalizeOrFail((string) $data['mobile']);
        $this->mobile->assertUnique($phone->e164);

        try {
            return DB::transaction(function () use ($actor, $data, $custom, $fields, $phone) {
                $lead = new Lead([
                    'name' => $data['name'],
                    'mobile_e164' => $phone->e164,
                    'mobile_country' => $phone->country,
                    'mobile_raw' => mb_substr((string) $data['mobile'], 0, 40),
                    'email' => $data['email'] ?? null,
                    'location' => $data['location'] ?? null,
                    'lead_source_id' => $data['lead_source_id'],
                    'lead_category_id' => $data['lead_category_id'] ?? null,
                    'lead_status_id' => $data['lead_status_id'],
                    'temperature' => $data['temperature'] ?? null,
                ]);
                $lead->assignment_state = LeadAssignmentState::Available;
                $lead->created_by = $actor->id;
                $lead->save();

                foreach ($fields as $field) {
                    if (($custom[$field->key] ?? null) !== null) {
                        $this->customValues->set($lead, $field, $custom[$field->key], null);
                    }
                }

                $this->activity->record($lead, LeadActivityType::Created, null, [], null, $actor->id);
                $this->audit->record('lead.created', $lead, [], ['name' => $lead->name, 'mobile' => $lead->mobile_e164]);

                return $lead;
            });
        } catch (UniqueConstraintViolationException) {
            throw LeadMobile::duplicate();
        }
    }
}
