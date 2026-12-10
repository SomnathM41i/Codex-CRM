<?php

namespace App\Models;

use App\Enums\CallOutcome;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\LeadCallFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A logged call. Belongs to the lead; the caller (user_id) never changes.
 */
class LeadCall extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<LeadCallFactory> */
    use HasFactory;

    protected $fillable = [
        'lead_id', 'assignment_id', 'user_id', 'called_at', 'duration_seconds', 'outcome',
        'customer_response', 'notes', 'provider', 'external_call_id', 'recording_url',
    ];

    protected function casts(): array
    {
        return [
            'outcome' => CallOutcome::class,
            'called_at' => 'datetime',
        ];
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

    /** @return BelongsTo<User, $this> */
    public function caller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
