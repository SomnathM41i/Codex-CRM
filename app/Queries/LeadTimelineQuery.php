<?php

namespace App\Queries;

use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\CallOutcome;
use App\Enums\LeadActivityType;
use App\Enums\LeadTemperature;
use App\Enums\LeadVisibilityScope;
use App\Enums\ReviewStatus;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadAssignment;
use App\Models\LeadReview;
use App\Models\Organization;
use App\Models\User;
use App\Support\Communications\CommunicationPresenter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A lead's timeline as one user may see it.
 *
 * OPEN-6: a manager who reaches a lead only because one of their teams handled it in the past
 * (the lead is now with another team) sees the history up to the moment it left their teams,
 * plus everything recorded under their teams' assignments — not what other teams did later.
 * Everyone else who can see the lead sees its whole history.
 */
final class LeadTimelineQuery
{
    public const PER_PAGE = 30;

    private ?string $timezone = null;

    public function __construct(
        private readonly VisibleLeadsQuery $visibleLeads,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function for(User $user, Lead $lead): LengthAwarePaginator
    {
        $query = LeadActivity::query()->where('lead_id', $lead->id)->with('user:id,name');
        $this->restrictForPastTeams($query, $user, $lead);

        $page = $query->latest('created_at')->latest('id')->paginate(self::PER_PAGE, pageName: 'history');

        return $page->through(fn (LeadActivity $activity) => $this->present($activity));
    }

    /**
     * Whether the timeline is cut for this user (shown as a note in the UI).
     */
    public function isRestricted(User $user, Lead $lead): bool
    {
        return $this->cutoff($user, $lead) !== null;
    }

    /**
     * @param  Builder<LeadActivity>  $query
     */
    private function restrictForPastTeams(Builder $query, User $user, Lead $lead): void
    {
        $cutoff = $this->cutoff($user, $lead);
        if ($cutoff === null) {
            return;
        }

        $teams = $user->managedTeamIds();
        $query->where(fn (Builder $q) => $q->whereIn('team_id', $teams)->orWhere('created_at', '<=', $cutoff));
    }

    /**
     * The moment the lead left this manager's teams, or null when the full history applies.
     */
    public function cutoff(User $user, Lead $lead): ?Carbon
    {
        if ($this->visibleLeads->scope($user) !== LeadVisibilityScope::Team) {
            return null;
        }

        $teams = $user->managedTeamIds();
        $current = $lead->current_assignment_id === null ? null : LeadAssignment::query()->find($lead->current_assignment_id);

        $isCurrent = ($current !== null && in_array((int) $current->team_id, $teams, true))
            || LeadAssignment::query()->where('lead_id', $lead->id)->where('kind', AssignmentKind::ManagerAllocation->value)
                ->where('assignee_id', $user->id)->whereIn('status', AssignmentStatus::OPEN)->exists()
            || ($teams !== [] && LeadReview::query()->where('lead_id', $lead->id)->whereIn('team_id', $teams)
                ->whereIn('status', [ReviewStatus::Pending->value, ReviewStatus::OnHold->value])->exists());

        if ($isCurrent || $teams === []) {
            return null;
        }

        $ended = LeadAssignment::query()->where('lead_id', $lead->id)->whereIn('team_id', $teams)
            ->selectRaw('MAX(COALESCE(ended_at, NOW())) AS last_end')->value('last_end');

        return $ended === null ? null : Carbon::parse((string) $ended);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(LeadActivity $activity): array
    {
        $p = $activity->properties ?? [];

        [$title, $details] = match ($activity->type) {
            LeadActivityType::Created => [__('Created the lead'), []],
            LeadActivityType::Imported => [__('Imported the lead'), []],
            LeadActivityType::StatusChanged => [__('Changed the status'), [self::change(__('Status'), $p['old'] ?? null, $p['new'] ?? null)]],
            LeadActivityType::TemperatureChanged => [__('Changed the temperature'), [self::change(__('Temperature'), self::temperature($p['old'] ?? null), self::temperature($p['new'] ?? null))]],
            LeadActivityType::CategoryChanged => [__('Changed the category'), [self::change(__('Category'), $p['old'] ?? null, $p['new'] ?? null)]],
            LeadActivityType::CustomFieldChanged => [__('Changed :field', ['field' => $p['field'] ?? '']), [self::change((string) ($p['field'] ?? ''), $p['old'] ?? null, $p['new'] ?? null)]],
            LeadActivityType::Updated => [__('Updated the lead'), array_map(
                fn (array $c) => self::change(Str::headline((string) ($c['field'] ?? '')), $c['old'] ?? null, $c['new'] ?? null),
                $p['changes'] ?? [],
            )],
            LeadActivityType::Closed => [($p['outcome'] ?? '') === 'converted' ? __('Closed the lead as converted') : __('Closed the lead as lost'), []],
            LeadActivityType::Deleted => [__('Deleted the lead'), array_filter([$p['reason'] ?? null])],
            LeadActivityType::CorrectionRequested => [__('Requested a correction'), [self::change((string) ($p['field'] ?? ''), $p['old'] ?? null, $p['new'] ?? null)]],
            LeadActivityType::CorrectionReviewed => [
                ($p['outcome'] ?? '') === 'approved' ? __('Approved a correction of :field', ['field' => $p['field'] ?? '']) : __('Rejected a correction of :field', ['field' => $p['field'] ?? '']),
                array_filter([$p['note'] ?? null]),
            ],
            LeadActivityType::Assigned => [__('Assigned to :name', ['name' => $p['to'] ?? '—']), array_filter([isset($p['days']) ? trans_choice('For :count day|For :count days', (int) $p['days']) : null])],
            LeadActivityType::Allocated => [__('Allocated to manager :name', ['name' => $p['to'] ?? '—']), []],
            LeadActivityType::Distributed => [__('Given to :name', ['name' => $p['to'] ?? '—']), array_filter([isset($p['days']) ? trans_choice('For :count day|For :count days', (int) $p['days']) : null])],
            LeadActivityType::Reassigned => [__('Reassigned from :from to :to', ['from' => $p['from'] ?? '—', 'to' => $p['to'] ?? '—']), array_filter([
                $p['reason'] ?? null,
                ! empty($p['followups']) ? trans_choice(':count pending follow-up moved along|:count pending follow-ups moved along', (int) $p['followups']) : null,
            ])],
            LeadActivityType::AssignmentExtended => [trans_choice('Extended the assignment by :count day|Extended the assignment by :count days', (int) ($p['days'] ?? 0)), array_filter([$p['reason'] ?? null])],
            LeadActivityType::AssignmentRevoked => [
                ! empty($p['deactivated']) ? __('Revoked: :name was deactivated', ['name' => $p['from'] ?? '—']) : __('Revoked :name\'s assignment', ['name' => $p['from'] ?? '—']),
                array_filter([
                    match ($p['destination'] ?? null) {
                        'hold' => __('Put on hold'), 'pool' => __('Back to the pool'), 'review' => __('Sent to review'), default => null
                    },
                    $p['reason'] ?? null,
                ]),
            ],
            LeadActivityType::AssignmentExpired => [__('The assignment expired; the lead went to review'), []],
            LeadActivityType::PutOnHold => [__('Put the lead on hold'), array_filter([$p['reason'] ?? null])],
            LeadActivityType::HoldReleased => [__('Released the hold; back to review'), []],
            LeadActivityType::ReturnedToPool => [__('Returned the lead to the pool'), array_filter([$p['reason'] ?? null])],
            LeadActivityType::Reopened => [__('Reopened the lead'), array_filter([
                isset($p['old']) || isset($p['new']) ? self::change(__('Status'), $p['old'] ?? null, $p['new'] ?? null) : null,
                $p['reason'] ?? null,
            ])],
            LeadActivityType::CallLogged => [__('Logged a call: :outcome', ['outcome' => CallOutcome::tryFrom((string) ($p['outcome'] ?? ''))?->label() ?? '—']), array_filter([
                ! empty($p['duration']) ? __('Duration :time', ['time' => self::duration((int) $p['duration'])]) : null,
                isset($p['called_at']) ? __('Called at :time', ['time' => $this->time($p['called_at'])]) : null,
            ])],
            LeadActivityType::NoteAdded => [__('Added a note'), array_filter([$p['excerpt'] ?? null])],
            LeadActivityType::NoteCorrected => [__('Corrected a note'), array_filter([$p['excerpt'] ?? null])],
            LeadActivityType::FollowupScheduled => [__('Scheduled a follow-up for :time', ['time' => $this->time($p['scheduled_at'] ?? null)]), array_filter([$p['notes'] ?? null])],
            LeadActivityType::FollowupCompleted => [__('Completed the follow-up of :time', ['time' => $this->time($p['scheduled_at'] ?? null)]), array_filter([
                ! empty($p['call_id']) ? __('With a logged call') : null,
                $p['notes'] ?? null,
            ])],
            LeadActivityType::FollowupCancelled => [__('Cancelled the follow-up of :time', ['time' => $this->time($p['scheduled_at'] ?? null)]), array_filter([
                CommunicationPresenter::cancelReason(isset($p['reason']) ? (string) $p['reason'] : null),
            ])],
            default => [$activity->type->label(), array_filter([$p['reason'] ?? null])],
        };

        return [
            'id' => $activity->id,
            'type' => $activity->type->value,
            'title' => $title,
            'details' => array_values($details),
            'user' => $activity->user?->name,
            'at' => $activity->created_at->toIso8601String(),
        ];
    }

    private static function change(string $label, mixed $old, mixed $new): string
    {
        $fmt = fn (mixed $v) => $v === null || $v === '' ? '—' : (string) $v;

        return "{$label}: {$fmt($old)} → {$fmt($new)}";
    }

    private static function temperature(?string $value): ?string
    {
        return $value === null ? null : LeadTemperature::tryFrom($value)?->label();
    }

    /** A stored instant, shown in the organization's timezone. */
    private function time(mixed $iso): string
    {
        if (! is_string($iso) || $iso === '') {
            return '—';
        }
        $this->timezone ??= (string) (Organization::query()->find($this->tenant->id())->timezone ?? config('app.timezone'));

        return Carbon::parse($iso)->setTimezone($this->timezone)->format('j M Y, g:i A');
    }

    private static function duration(int $seconds): string
    {
        return $seconds >= 60 ? sprintf('%d min %02d s', intdiv($seconds, 60), $seconds % 60) : "{$seconds} s";
    }
}
