<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit record of one follow-up moving from one telecaller/assignment to another.
 */
class LeadFollowupTransfer extends Model
{
    use AppendOnly, BelongsToOrganization;

    public $timestamps = false;

    protected $fillable = [
        'followup_id', 'lead_id', 'from_user_id', 'to_user_id', 'from_assignment_id',
        'to_assignment_id', 'review_id', 'transferred_by', 'transferred_at', 'reason',
    ];

    protected function casts(): array
    {
        return ['transferred_at' => 'datetime'];
    }

    /** @return BelongsTo<LeadFollowup, $this> */
    public function followup(): BelongsTo
    {
        return $this->belongsTo(LeadFollowup::class, 'followup_id');
    }

    /** @return BelongsTo<User, $this> */
    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function transferredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by');
    }
}
