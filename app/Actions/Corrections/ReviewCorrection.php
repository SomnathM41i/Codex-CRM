<?php

namespace App\Actions\Corrections;

use App\Actions\Leads\UpdateLead;
use App\Enums\CorrectionStatus;
use App\Enums\LeadActivityType;
use App\Models\Lead;
use App\Models\LeadCorrectionRequest;
use App\Models\User;
use App\Notifications\CorrectionReviewed;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\Audit\AuditLogger;
use App\Support\CustomFields\CustomFieldValueParser;
use App\Support\Leads\LeadMobile;
use App\Support\Notifications\Notify;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approves (applies the change through UpdateLead, so duplicate checks and history run
 * again) or rejects a pending correction request. People cannot review their own requests.
 */
final class ReviewCorrection
{
    public function __construct(
        private readonly UpdateLead $update,
        private readonly CustomFieldValueParser $parser,
        private readonly LeadMobile $mobile,
        private readonly LeadActivityRecorder $activity,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, LeadCorrectionRequest $request, bool $approve, ?string $note): void
    {
        DB::transaction(function () use ($actor, $request, $approve, $note) {
            $locked = LeadCorrectionRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== CorrectionStatus::Pending) {
                throw ValidationException::withMessages(['review_note' => __('This request has already been reviewed.')]);
            }
            if ((int) $locked->requested_by === (int) $actor->id) {
                throw ValidationException::withMessages(['review_note' => __('You cannot review your own request.')]);
            }

            /** @var Lead $lead */
            $lead = Lead::query()->findOrFail($locked->lead_id);

            if ($approve) {
                $this->apply($actor, $lead, $locked);
            }

            $locked->fill([
                'status' => $approve ? CorrectionStatus::Approved : CorrectionStatus::Rejected,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);
            $locked->reviewed_by = $actor->id;
            $locked->save();

            $this->activity->record($lead, LeadActivityType::CorrectionReviewed, $locked, [
                'field' => RequestCorrection::label($locked->field),
                'outcome' => $locked->status->value,
                'note' => $note,
            ], null, $actor->id);
            $this->audit->record('correction.'.$locked->status->value, $locked, [], [
                'lead_id' => $lead->id, 'field' => $locked->field, 'proposed' => $locked->proposed_value,
            ]);

            Notify::users((int) $locked->requested_by, new CorrectionReviewed((int) $lead->organization_id, (int) $lead->id, RequestCorrection::label($locked->field), $approve, $note));

            $request->setRawAttributes($locked->getAttributes(), true);
        });
    }

    private function apply(User $actor, Lead $lead, LeadCorrectionRequest $request): void
    {
        $field = $request->field;

        try {
            if (in_array($field, ['name', 'mobile', 'email'], true)) {
                $this->update->handle($actor, $lead, [$field => $request->proposed_value]);

                return;
            }

            $definition = RequestCorrection::customField($field);
            [$value, $error] = $this->parser->parse($definition, $request->proposed_value, $this->mobile->defaultCountry());
            if ($error !== null) {
                throw ValidationException::withMessages(['review_note' => $definition->label.': '.$error]);
            }

            $this->update->handle($actor, $lead, [], [$definition->key => $value], collect([$definition]));
        } catch (ValidationException $e) {
            // e.g. the proposed mobile now belongs to another lead: the request stays pending.
            throw ValidationException::withMessages(['review_note' => __('Cannot apply this correction: :reason', ['reason' => collect($e->errors())->flatten()->first()])]);
        }
    }
}
