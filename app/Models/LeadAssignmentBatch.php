<?php

namespace App\Models;

use App\Enums\AssignmentBatchMethod;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One bulk assignment / allocation action (reports, grouped notifications).
 */
class LeadAssignmentBatch extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['created_by', 'method', 'duration_days', 'lead_count', 'filters', 'status'];

    protected function casts(): array
    {
        return [
            'method' => AssignmentBatchMethod::class,
            'filters' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<LeadAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(LeadAssignment::class, 'batch_id');
    }
}
