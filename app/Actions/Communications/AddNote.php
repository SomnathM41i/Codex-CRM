<?php

namespace App\Actions\Communications;

use App\Actions\Communications\Concerns\LocksLeadForCommunication;
use App\Enums\LeadActivityType;
use App\Models\Lead;
use App\Models\LeadNote;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds a note (§5.12, decision L). Notes are immutable and never deleted. A correction is a new
 * note that points at the note it corrects; both stay visible, so nothing is silently rewritten.
 */
final class AddNote
{
    use LocksLeadForCommunication;

    public function __construct(private readonly LeadActivityRecorder $activity) {}

    public function handle(User $actor, Lead $lead, string $body, ?int $correctsNoteId = null): LeadNote
    {
        return DB::transaction(function () use ($actor, $lead, $body, $correctsNoteId) {
            $locked = $this->lockForCommunication($actor, $lead);

            $corrected = null;
            if ($correctsNoteId !== null) {
                // Same lead only; the organization scope already rules out other tenants.
                $corrected = LeadNote::query()->whereKey($correctsNoteId)->where('lead_id', $locked->id)->first()
                    ?? throw ValidationException::withMessages(['corrects_note_id' => __('That note does not belong to this lead.')]);
            }

            $note = new LeadNote([
                'lead_id' => $locked->id,
                'assignment_id' => $locked->current_assignment_id,
                'body' => $body,
                'corrects_note_id' => $corrected?->id,
            ]);
            $note->user_id = $actor->id;
            $note->save();

            $this->activity->record(
                $locked,
                $corrected === null ? LeadActivityType::NoteAdded : LeadActivityType::NoteCorrected,
                $note,
                array_filter(['excerpt' => mb_strimwidth($body, 0, 140, '…'), 'corrects_note_id' => $corrected?->id]),
                null,
                $actor->id,
            );

            return $note;
        });
    }
}
