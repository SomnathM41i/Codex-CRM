<?php

namespace App\Actions\Corrections;

use App\Enums\CorrectionStatus;
use App\Enums\LeadActivityType;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadCorrectionRequest;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\CustomFields\CustomFieldValueParser;
use App\Support\CustomFields\LeadCustomValues;
use App\Support\Leads\LeadMobile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Decision L: a telecaller cannot change identity (or read-only) fields, but can ask a
 * reviewer to. The proposed value is validated now, so reviewers only see usable proposals.
 * One pending request per lead and field at a time.
 */
final class RequestCorrection
{
    public function __construct(
        private readonly LeadMobile $mobile,
        private readonly CustomFieldValueParser $parser,
        private readonly LeadCustomValues $customValues,
        private readonly LeadActivityRecorder $activity,
    ) {}

    public function handle(User $actor, Lead $lead, string $field, string $proposed, string $reason): LeadCorrectionRequest
    {
        [$current, $proposed] = $this->values($lead, $field, trim($proposed));

        return DB::transaction(function () use ($actor, $lead, $field, $current, $proposed, $reason) {
            Lead::query()->whereKey($lead->id)->lockForUpdate()->firstOrFail();

            $pending = LeadCorrectionRequest::query()->where('lead_id', $lead->id)->where('field', $field)
                ->where('status', CorrectionStatus::Pending->value)->exists();
            if ($pending) {
                throw ValidationException::withMessages(['field' => __('A correction for this field is already waiting for review.')]);
            }

            $request = new LeadCorrectionRequest([
                'lead_id' => $lead->id, 'field' => $field, 'current_value' => $current,
                'proposed_value' => $proposed, 'reason' => $reason, 'status' => CorrectionStatus::Pending,
            ]);
            $request->requested_by = $actor->id;
            $request->save();

            $this->activity->record($lead, LeadActivityType::CorrectionRequested, $request, [
                'field' => self::label($field), 'old' => $current, 'new' => $proposed,
            ], null, $actor->id);

            return $request;
        });
    }

    /**
     * Current and proposed value as text; the proposal is checked and normalized.
     *
     * @return array{0: string|null, 1: string}
     */
    private function values(Lead $lead, string $field, string $proposed): array
    {
        if ($proposed === '') {
            throw ValidationException::withMessages(['proposed_value' => __('Enter the correct value.')]);
        }

        switch ($field) {
            case 'name':
                if (mb_strlen($proposed) > 150) {
                    throw ValidationException::withMessages(['proposed_value' => __('The name may not be longer than 150 characters.')]);
                }

                return [$lead->name, $proposed];
            case 'email':
                if (mb_strlen($proposed) > 255 || filter_var($proposed, FILTER_VALIDATE_EMAIL) === false) {
                    throw ValidationException::withMessages(['proposed_value' => __('Enter a valid email address.')]);
                }

                return [$lead->email, mb_strtolower($proposed)];
            case 'mobile':
                $phone = $this->mobile->normalizeOrFail($proposed, 'proposed_value');
                $this->mobile->assertUnique($phone->e164, $lead, 'proposed_value');

                return [$lead->mobile_e164, $phone->e164];
        }

        $definition = self::customField($field);
        [$value, $error] = $this->parser->parse($definition, $proposed, $this->mobile->defaultCountry());
        if ($error !== null) {
            throw ValidationException::withMessages(['proposed_value' => $definition->label.': '.$error]);
        }

        $current = $this->customValues->of($lead)->get($definition->id);

        return [
            LeadCustomValues::display($definition, LeadCustomValues::raw($definition, $current)),
            is_array($value) ? implode(', ', $value) : (is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value),
        ];
    }

    public static function customField(string $field): CustomFieldDefinition
    {
        $definition = str_starts_with($field, 'custom:')
            ? CustomFieldDefinition::query()->where('entity', 'lead')->active()->where('key', substr($field, 7))->first()
            : null;

        if ($definition === null) {
            throw ValidationException::withMessages(['field' => __('This field cannot be corrected.')]);
        }

        return $definition;
    }

    public static function label(string $field): string
    {
        return match ($field) {
            'name' => __('Name'),
            'mobile' => __('Mobile'),
            'email' => __('Email'),
            default => CustomFieldDefinition::query()->where('entity', 'lead')->where('key', substr($field, 7))->value('label') ?? $field,
        };
    }
}
