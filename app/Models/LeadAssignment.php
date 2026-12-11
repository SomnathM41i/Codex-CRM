<?php

namespace App\Models;

use App\Enums\AssignmentEndReason;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\LeadAssignmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One person's window on one lead (manager allocation or telecaller assignment).
 * Rows are never reactivated: re-assigning the same person creates a new row.
 * The database guarantees at most one OPEN row per lead (open_lead_id unique index).
 */
class LeadAssignment extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<LeadAssignmentFactory> */
    use HasFactory;

    /** open_lead_id is a generated column and must never be written. */
    protected $fillable = [
        'lead_id', 'kind', 'assignee_id', 'assigned_by', 'team_id', 'batch_id', 'previous_assignment_id',
        'review_id', 'duration_days', 'assigned_at', 'expires_at', 'original_expires_at', 'extension_count',
        'status', 'ended_at', 'ended_by', 'end_reason', 'expiry_warning_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => AssignmentKind::class,
            'status' => AssignmentStatus::class,
            'end_reason' => AssignmentEndReason::class,
            'assigned_at' => 'datetime',
            'expires_at' => 'datetime',
            'original_expires_at' => 'datetime',
            'ended_at' => 'datetime',
            'expiry_warning_sent_at' => 'datetime',
        ];
    }

    /**
     * True only while the assignment grants access RIGHT NOW. Access is checked against the
     * clock, so it ends at the exact expiry second even before the scheduler has run.
     */
    public function grantsAccessNow(): bool
    {
        return $this->status === AssignmentStatus::Active
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /** @param  Builder<LeadAssignment>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', AssignmentStatus::OPEN);
    }

    /** Active AND not past expiry (the access rule). @param  Builder<LeadAssignment>  $query */
    public function scopeGrantingAccess(Builder $query): void
    {
        $query->where('status', AssignmentStatus::Active->value)
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<LeadAssignmentBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(LeadAssignmentBatch::class, 'batch_id');
    }

    /** @return BelongsTo<LeadAssignment, $this> */
    public function previous(): BelongsTo
    {
        return $this->belongsTo(LeadAssignment::class, 'previous_assignment_id');
    }

    /**
     * The review that created this assignment, if any.
     *
     * @return BelongsTo<LeadReview, $this>
     */
    public function review(): BelongsTo
    {
        return $this->belongsTo(LeadReview::class, 'review_id');
    }

    /** @return BelongsTo<User, $this> */
    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    /** @return HasMany<LeadFollowup, $this> */
    public function followups(): HasMany
    {
        return $this->hasMany(LeadFollowup::class, 'assignment_id');
    }
}
