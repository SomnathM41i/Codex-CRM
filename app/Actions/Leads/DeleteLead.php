<?php

namespace App\Actions\Leads;

use App\Enums\LeadActivityType;
use App\Models\Lead;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Soft-deletes a lead with a reason. Its history stays, and its mobile number still blocks
 * duplicates (decision I). A lead someone is working on must be taken back first.
 */
final class DeleteLead
{
    public function __construct(private readonly LeadActivityRecorder $activity, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Lead $lead, string $reason): void
    {
        DB::transaction(function () use ($actor, $lead, $reason) {
            $locked = Lead::query()->whereKey($lead->id)->lockForUpdate()->firstOrFail();

            if ($locked->current_assignment_id !== null) {
                throw ValidationException::withMessages(['reason' => __('This lead is assigned. Revoke the assignment before deleting it.')]);
            }

            $this->activity->record($locked, LeadActivityType::Deleted, null, ['reason' => $reason], null, $actor->id);
            $this->audit->record('lead.deleted', $locked, [], ['name' => $locked->name, 'mobile' => $locked->mobile_e164, 'reason' => $reason]);
            $locked->delete();
        });
    }
}
