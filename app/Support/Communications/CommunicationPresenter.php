<?php

namespace App\Support\Communications;

use App\Actions\Followups\CloseFollowup;
use App\Actions\Leads\CloseLead;
use App\Enums\CallOutcome;
use App\Enums\FollowupStatus;
use App\Models\Lead;
use App\Models\LeadCall;
use App\Models\LeadFollowup;
use App\Models\LeadNote;
use App\Models\User;
use App\Queries\LeadTimelineQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * Calls, notes and follow-ups for the lead page. A manager looking at a lead that has left
 * their teams sees the same history window as the timeline (records up to the moment it left).
 */
final class CommunicationPresenter
{
    public function __construct(private readonly LeadTimelineQuery $timeline) {}

    /** @return array<string, mixed> */
    public function forLead(User $user, Lead $lead): array
    {
        $cutoff = $this->timeline->cutoff($user, $lead);
        $limit = max(1, (int) config('crm.communications.history_limit'));
        $before = fn ($q) => $cutoff === null ? $q : $q->where('created_at', '<=', $cutoff);

        $calls = LeadCall::query()->where('lead_id', $lead->id)->tap($before)->with('caller:id,name')
            ->latest('called_at')->latest('id')->limit($limit)->get();

        $notes = LeadNote::query()->where('lead_id', $lead->id)->tap($before)->with('author:id,name')
            ->latest('id')->limit($limit)->get();
        $corrected = LeadNote::query()->whereIn('corrects_note_id', $notes->modelKeys())->pluck('corrects_note_id')->flip();
        $originals = LeadNote::query()->whereIn('id', $notes->pluck('corrects_note_id')->filter()->unique()->all())
            ->get(['id', 'body', 'created_at'])->keyBy('id');

        $pending = LeadFollowup::query()->where('lead_id', $lead->id)->tap($before)->where('status', FollowupStatus::Pending->value)
            ->with(['assignee:id,name', 'creator:id,name'])->orderBy('scheduled_at')->get();
        $closed = LeadFollowup::query()->where('lead_id', $lead->id)->tap($before)->where('status', '!=', FollowupStatus::Pending->value)
            ->with(['assignee:id,name', 'creator:id,name', 'completer:id,name', 'canceller:id,name'])->latest('updated_at')->limit(20)->get();

        return [
            'canLog' => Gate::forUser($user)->allows('logCommunication', $lead),
            'canSchedule' => $lead->closed_at === null && Gate::forUser($user)->allows('logCommunication', $lead),
            'restricted' => $cutoff !== null,
            'outcomes' => CallOutcome::options(),
            'calls' => $calls->map(fn (LeadCall $c) => [
                'id' => $c->id,
                'called_at' => $c->called_at->toIso8601String(),
                'duration' => (int) $c->duration_seconds,
                'outcome' => $c->outcome->value,
                'outcome_label' => $c->outcome->label(),
                'customer_response' => $c->customer_response,
                'notes' => $c->notes,
                'caller' => $c->caller?->name,
            ])->values(),
            'notes' => $notes->map(fn (LeadNote $n) => [
                'id' => $n->id,
                'body' => $n->body,
                'author' => $n->author?->name,
                'created_at' => $n->created_at?->toIso8601String(),
                'corrected' => $corrected->has($n->id),
                'corrects' => $n->corrects_note_id === null ? null : [
                    'id' => (int) $n->corrects_note_id,
                    'excerpt' => mb_strimwidth((string) $originals->get($n->corrects_note_id)?->body, 0, 140, '…'),
                ],
            ])->values(),
            'followups' => [
                'pending' => $pending->map(fn (LeadFollowup $f) => self::followup($f))->values(),
                'closed' => $closed->map(fn (LeadFollowup $f) => self::followup($f))->values(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function followup(LeadFollowup $f): array
    {
        return [
            'id' => $f->id,
            'lead_id' => (int) $f->lead_id,
            'scheduled_at' => $f->scheduled_at->toIso8601String(),
            'overdue' => $f->isOverdue(),
            'notes' => $f->notes,
            'status' => $f->status->value,
            'assigned_to' => $f->relationLoaded('assignee') ? $f->assignee?->name : null,
            'created_by' => $f->relationLoaded('creator') ? $f->creator?->name : null,
            'completed_at' => $f->completed_at?->toIso8601String(),
            'completed_by' => $f->relationLoaded('completer') ? $f->completer?->name : null,
            'completion_notes' => $f->completion_notes,
            'cancelled_at' => $f->cancelled_at?->toIso8601String(),
            'cancelled_by' => $f->relationLoaded('canceller') ? $f->canceller?->name : null,
            'cancel_reason' => self::cancelReason($f->cancel_reason),
            'by_call' => $f->lead_call_id !== null,
        ];
    }

    public static function cancelReason(?string $reason): ?string
    {
        return match ($reason) {
            CloseFollowup::RESCHEDULED => __('Rescheduled'),
            CloseLead::FOLLOWUP_CANCEL_REASON => __('The lead was closed'),
            default => $reason,
        };
    }

    /** Today's bounds in the organization's timezone, as UTC instants. */
    public static function todayBounds(?string $timezone): array
    {
        $now = Carbon::now($timezone ?? config('app.timezone'));

        return [$now->copy()->startOfDay()->utc(), $now->copy()->endOfDay()->utc()];
    }
}
