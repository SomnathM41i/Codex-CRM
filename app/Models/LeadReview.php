<?php

namespace App\Models;

use App\Enums\ReviewStatus;
use App\Enums\ReviewTrigger;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Manager review queue entry, created when a telecaller assignment ends without a successor.
 * team_id NULL means the Client Admin queue.
 */
class LeadReview extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'lead_id', 'assignment_id', 'trigger', 'team_id', 'previous_user_id', 'status',
        'decided_by', 'decided_at', 'decision_reason', 'new_assignment_id',
    ];

    protected function casts(): array
    {
        return [
            'trigger' => ReviewTrigger::class,
            'status' => ReviewStatus::class,
            'decided_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * The assignment whose end created this review.
     *
     * @return BelongsTo<LeadAssignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(LeadAssignment::class, 'assignment_id');
    }

    /** @return BelongsTo<LeadAssignment, $this> */
    public function newAssignment(): BelongsTo
    {
        return $this->belongsTo(LeadAssignment::class, 'new_assignment_id');
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function previousUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
