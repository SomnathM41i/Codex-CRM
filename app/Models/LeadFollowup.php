<?php

namespace App\Models;

use App\Enums\FollowupStatus;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\LeadFollowupFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Scheduled follow-up. On reassignment only assigned_to and assignment_id change;
 * scheduled_at, notes, created_by and origin_assignment_id are never modified.
 * "Overdue" is computed: pending AND scheduled_at in the past.
 */
class LeadFollowup extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<LeadFollowupFactory> */
    use HasFactory;

    protected $fillable = [
        'lead_id', 'origin_assignment_id', 'assignment_id', 'created_by', 'assigned_to', 'scheduled_at',
        'notes', 'status', 'completed_at', 'completed_by', 'completion_notes', 'cancelled_at',
        'cancelled_by', 'cancel_reason', 'lead_call_id', 'reminder_sent_at', 'overdue_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => FollowupStatus::class,
            'scheduled_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'overdue_notified_at' => 'datetime',
        ];
    }

    public function isOverdue(): bool
    {
        return $this->status === FollowupStatus::Pending && $this->scheduled_at->isPast();
    }

    /** @param  Builder<LeadFollowup>  $query */
    public function scopePending(Builder $query): void
    {
        $query->where('status', FollowupStatus::Pending->value);
    }

    /** @param  Builder<LeadFollowup>  $query */
    public function scopeOverdue(Builder $query): void
    {
        $query->where('status', FollowupStatus::Pending->value)->where('scheduled_at', '<', now());
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<LeadAssignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(LeadAssignment::class);
    }

    /** @return BelongsTo<LeadAssignment, $this> */
    public function originAssignment(): BelongsTo
    {
        return $this->belongsTo(LeadAssignment::class, 'origin_assignment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<User, $this> */
    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return BelongsTo<LeadCall, $this> */
    public function call(): BelongsTo
    {
        return $this->belongsTo(LeadCall::class, 'lead_call_id');
    }

    /** @return HasMany<LeadFollowupTransfer, $this> */
    public function transfers(): HasMany
    {
        return $this->hasMany(LeadFollowupTransfer::class, 'followup_id');
    }
}
