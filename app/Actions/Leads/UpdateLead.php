<?php

namespace App\Actions\Leads;

use App\Enums\LeadActivityType;
use App\Enums\LeadStage;
use App\Enums\LeadTemperature;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadCategory;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\Audit\AuditLogger;
use App\Support\CustomFields\LeadCustomValues;
use App\Support\Leads\LeadMobile;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applies the changes a user is allowed to make to a lead. The caller (LeadRequest) passes
 * only the keys the user may change; every actual change becomes a timeline entry, identity
 * changes also an audit entry. Moving to a won/lost status closes the lead (CloseLead).
 */
final class UpdateLead
{
    public const IDENTITY = ['name', 'mobile', 'email'];

    public const DETAILS = ['location', 'lead_source_id', 'lead_category_id'];

    public const WORKING = ['lead_status_id', 'temperature'];

    public function __construct(
        private readonly LeadMobile $mobile,
        private readonly LeadCustomValues $customValues,
        private readonly LeadActivityRecorder $activity,
        private readonly AuditLogger $audit,
        private readonly CloseLead $close,
    ) {}

    /**
     * @param  array<string, mixed>  $data  only keys the user may change
     * @param  array<string, mixed>  $custom  key => parsed value (null = clear), only editable fields
     * @param  Collection<int, CustomFieldDefinition>  $fields  the editable fields
     * @return int number of changes
     */
    public function handle(User $actor, Lead $lead, array $data, array $custom = [], ?Collection $fields = null): int
    {
        try {
            return DB::transaction(function () use ($actor, $lead, $data, $custom, $fields) {
                $locked = Lead::query()->whereKey($lead->id)->lockForUpdate()->firstOrFail();
                $changes = 0;

                $changes += $this->identity($actor, $locked, $data);
                $changes += $this->details($actor, $locked, $data);
                $changes += $this->custom($actor, $locked, $custom, $fields ?? collect());
                $changes += $this->temperature($actor, $locked, $data);
                $changes += $this->status($actor, $locked, $data); // last: closing ends the assignment

                $lead->setRawAttributes($locked->getAttributes(), true);

                return $changes;
            });
        } catch (UniqueConstraintViolationException) {
            throw LeadMobile::duplicate();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function identity(User $actor, Lead $lead, array $data): int
    {
        $old = ['name' => $lead->name, 'mobile' => $lead->mobile_e164, 'email' => $lead->email];

        if (array_key_exists('name', $data)) {
            $lead->name = (string) $data['name'];
        }
        if (array_key_exists('email', $data)) {
            $lead->email = $data['email'] === null || $data['email'] === '' ? null : mb_strtolower((string) $data['email']);
        }
        if (array_key_exists('mobile', $data)) {
            $phone = $this->mobile->normalizeOrFail((string) $data['mobile']);
            if ($phone->e164 !== $lead->mobile_e164) {
                $this->mobile->assertUnique($phone->e164, $lead);
                $lead->forceFill(['mobile_e164' => $phone->e164, 'mobile_country' => $phone->country, 'mobile_raw' => mb_substr($phone->raw, 0, 40)]);
            }
        }

        $new = ['name' => $lead->name, 'mobile' => $lead->mobile_e164, 'email' => $lead->email];
        $diff = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)));
        if ($diff === []) {
            return 0;
        }

        $lead->save();
        $this->activity->record($lead, LeadActivityType::Updated, null, [
            'changes' => array_map(fn (string $k) => ['field' => $k, 'old' => $old[$k], 'new' => $new[$k]], $diff),
        ], null, $actor->id);
        $this->audit->record('lead.identity_updated', $lead, array_intersect_key($old, array_flip($diff)), array_intersect_key($new, array_flip($diff)));

        return count($diff);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function details(User $actor, Lead $lead, array $data): int
    {
        $count = 0;

        if (array_key_exists('lead_category_id', $data) && (int) $data['lead_category_id'] !== (int) $lead->lead_category_id) {
            $names = LeadCategory::query()->whereIn('id', array_filter([$lead->lead_category_id, $data['lead_category_id']]))->pluck('name', 'id');
            $this->activity->record($lead, LeadActivityType::CategoryChanged, null, [
                'old' => $names[$lead->lead_category_id] ?? null, 'new' => $names[$data['lead_category_id']] ?? null,
            ], null, $actor->id);
            $lead->lead_category_id = $data['lead_category_id'] === null ? null : (int) $data['lead_category_id'];
            $count++;
        }

        $changes = [];
        if (array_key_exists('location', $data) && (string) $data['location'] !== (string) $lead->location) {
            $changes[] = ['field' => 'location', 'old' => $lead->location, 'new' => $data['location']];
            $lead->location = $data['location'] === '' ? null : $data['location'];
        }
        if (array_key_exists('lead_source_id', $data) && (int) $data['lead_source_id'] !== (int) $lead->lead_source_id) {
            $names = LeadSource::query()->whereIn('id', [$lead->lead_source_id, $data['lead_source_id']])->pluck('name', 'id');
            $changes[] = ['field' => 'source', 'old' => $names[$lead->lead_source_id] ?? null, 'new' => $names[$data['lead_source_id']] ?? null];
            $lead->lead_source_id = (int) $data['lead_source_id'];
        }
        if ($changes !== []) {
            $this->activity->record($lead, LeadActivityType::Updated, null, ['changes' => $changes], null, $actor->id);
        }

        if ($count + count($changes) > 0) {
            $lead->save();
        }

        return $count + count($changes);
    }

    /**
     * @param  array<string, mixed>  $custom
     * @param  Collection<int, CustomFieldDefinition>  $fields
     */
    private function custom(User $actor, Lead $lead, array $custom, Collection $fields): int
    {
        if ($custom === []) {
            return 0;
        }

        $current = $this->customValues->of($lead);
        $count = 0;
        foreach ($fields as $field) {
            if (! array_key_exists($field->key, $custom)) {
                continue;
            }
            $change = $this->customValues->set($lead, $field, $custom[$field->key], $current->get($field->id));
            if ($change !== null) {
                $this->activity->record($lead, LeadActivityType::CustomFieldChanged, null, [
                    'field' => $field->label, 'key' => $field->key, 'old' => $change[0], 'new' => $change[1],
                ], null, $actor->id);
                $count++;
            }
        }

        if ($count > 0) {
            $lead->touch();
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function temperature(User $actor, Lead $lead, array $data): int
    {
        if (! array_key_exists('temperature', $data)) {
            return 0;
        }

        $new = $data['temperature'] === null || $data['temperature'] === '' ? null : LeadTemperature::from((string) $data['temperature']);
        if ($new === $lead->temperature) {
            return 0;
        }

        $this->activity->record($lead, LeadActivityType::TemperatureChanged, null, [
            'old' => $lead->temperature?->value, 'new' => $new?->value,
        ], null, $actor->id);
        $lead->temperature = $new;
        $lead->save();

        return 1;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function status(User $actor, Lead $lead, array $data): int
    {
        if (! array_key_exists('lead_status_id', $data) || (int) $data['lead_status_id'] === (int) $lead->lead_status_id) {
            return 0;
        }

        if ($lead->closed_at !== null) {
            throw ValidationException::withMessages(['lead_status_id' => __('This lead is closed, so its status cannot be changed.')]);
        }

        $statuses = LeadStatus::query()->whereIn('id', [$lead->lead_status_id, $data['lead_status_id']])->get()->keyBy('id');
        $new = $statuses->get((int) $data['lead_status_id']);
        if ($new === null || ! $new->is_active) {
            throw ValidationException::withMessages(['lead_status_id' => __('Choose an active status.')]);
        }

        $this->activity->record($lead, LeadActivityType::StatusChanged, $new, [
            'old' => $statuses->get((int) $lead->lead_status_id)?->name, 'new' => $new->name,
        ], null, $actor->id);

        $lead->lead_status_id = $new->id;
        $lead->save();

        if ($new->stage !== LeadStage::Open) {
            $this->close->handle($lead, $new->stage, $actor);
        }

        return 1;
    }
}
