<?php

namespace App\Models;

use App\Enums\TeamMemberRole;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\TeamMemberFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sales-team membership. Rows are closed (left_at), never deleted, so history survives.
 * The database allows one active membership per team+user and one active team per telecaller.
 */
class TeamMember extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<TeamMemberFactory> */
    use HasFactory;

    protected $fillable = ['team_id', 'user_id', 'member_role', 'joined_at', 'left_at'];

    protected function casts(): array
    {
        return [
            'member_role' => TeamMemberRole::class,
            'joined_at' => 'datetime',
            'left_at' => 'datetime',
        ];
    }

    /** @param  Builder<TeamMember>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('left_at');
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /** @return BelongsTo<User, $this> */
    public function removedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'removed_by');
    }
}
