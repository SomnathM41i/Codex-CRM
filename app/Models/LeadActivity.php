<?php

namespace App\Models;

use App\Enums\LeadActivityType;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One event on a lead's timeline. Append-only; points at the subject record
 * (call, note, follow-up, assignment…) instead of copying it.
 */
class LeadActivity extends Model
{
    use AppendOnly, BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $fillable = [
        'lead_id', 'user_id', 'assignment_id', 'team_id', 'type',
        'subject_type', 'subject_id', 'properties', 'support_session_id',
    ];

    protected function casts(): array
    {
        return [
            'type' => LeadActivityType::class,
            'properties' => 'array',
        ];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<LeadAssignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(LeadAssignment::class);
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
