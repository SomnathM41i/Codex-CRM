<?php

namespace App\Models;

use App\Enums\FollowupStatus;
use App\Enums\LeadAssignmentState;
use App\Enums\LeadTemperature;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The customer record. The organization owns the lead; the lead owns its history.
 * People get time-limited access through lead_assignments — history is never copied.
 *
 * assignment_state, current_assignment_id and held_by are changed ONLY by assignment
 * Actions, inside the same transaction as the lead_assignments change.
 */
class Lead extends Model
{
    use BelongsToOrganization, SoftDeletes;

    /** @use HasFactory<LeadFactory> */
    use HasFactory;

    protected $fillable = [
        'lead_import_id', 'lead_source_id', 'lead_category_id', 'lead_status_id', 'temperature',
        'name', 'mobile_e164', 'mobile_country', 'mobile_raw', 'email', 'location',
    ];

    protected function casts(): array
    {
        return [
            'temperature' => LeadTemperature::class,
            'assignment_state' => LeadAssignmentState::class,
            'closed_at' => 'datetime',
            'converted_at' => 'datetime',
            'last_contacted_at' => 'datetime',
            'next_followup_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<LeadStatus, $this> */
    public function status(): BelongsTo
    {
        return $this->belongsTo(LeadStatus::class, 'lead_status_id');
    }

    /** @return BelongsTo<LeadSource, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class, 'lead_source_id');
    }

    /** @return BelongsTo<LeadCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(LeadCategory::class, 'lead_category_id');
    }

    /** @return BelongsTo<LeadImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(LeadImport::class, 'lead_import_id');
    }

    /** @return BelongsTo<LeadAssignment, $this> */
    public function currentAssignment(): BelongsTo
    {
        return $this->belongsTo(LeadAssignment::class, 'current_assignment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function heldBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'held_by');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Complete assignment history.
     *
     * @return HasMany<LeadAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(LeadAssignment::class);
    }

    /** @return HasMany<LeadReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(LeadReview::class);
    }

    /** @return HasMany<LeadCall, $this> */
    public function calls(): HasMany
    {
        return $this->hasMany(LeadCall::class);
    }

    /** @return HasMany<LeadNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(LeadNote::class);
    }

    /** @return HasMany<LeadFollowup, $this> */
    public function followups(): HasMany
    {
        return $this->hasMany(LeadFollowup::class);
    }

    /**
     * Pending follow-ups, including overdue ones.
     *
     * @return HasMany<LeadFollowup, $this>
     */
    public function pendingFollowups(): HasMany
    {
        return $this->followups()->where('status', FollowupStatus::Pending->value);
    }

    /** @return HasMany<LeadActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class);
    }

    /** @return HasMany<LeadCustomFieldValue, $this> */
    public function customFieldValues(): HasMany
    {
        return $this->hasMany(LeadCustomFieldValue::class);
    }

    /** @return HasMany<LeadCorrectionRequest, $this> */
    public function correctionRequests(): HasMany
    {
        return $this->hasMany(LeadCorrectionRequest::class);
    }
}
