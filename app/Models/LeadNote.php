<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\LeadNoteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Immutable note (decision L). A correction is a new note with corrects_note_id set.
 */
class LeadNote extends Model
{
    use AppendOnly, BelongsToOrganization;

    /** @use HasFactory<LeadNoteFactory> */
    use HasFactory;

    protected $fillable = ['lead_id', 'assignment_id', 'user_id', 'body', 'corrects_note_id'];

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
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<LeadNote, $this> */
    public function corrects(): BelongsTo
    {
        return $this->belongsTo(LeadNote::class, 'corrects_note_id');
    }

    /** @return HasMany<LeadNote, $this> */
    public function corrections(): HasMany
    {
        return $this->hasMany(LeadNote::class, 'corrects_note_id');
    }
}
