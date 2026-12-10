<?php

namespace App\Models;

use App\Enums\TeamMemberRole;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\TeamFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A SALES team (not a Spatie "team"). Membership history lives in team_members.
 */
class Team extends Model
{
    use BelongsToOrganization, SoftDeletes;

    /** @use HasFactory<TeamFactory> */
    use HasFactory;

    protected $fillable = ['name', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * All memberships including history.
     *
     * @return HasMany<TeamMember, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(TeamMember::class);
    }

    /** @return HasMany<TeamMember, $this> */
    public function activeMemberships(): HasMany
    {
        return $this->memberships()->whereNull('left_at');
    }

    /** @return HasMany<TeamMember, $this> */
    public function activeManagers(): HasMany
    {
        return $this->activeMemberships()->where('member_role', TeamMemberRole::Manager->value);
    }

    /** @return HasMany<TeamMember, $this> */
    public function activeTelecallers(): HasMany
    {
        return $this->activeMemberships()->where('member_role', TeamMemberRole::Telecaller->value);
    }

    /**
     * Assignments that carry this team as their snapshot.
     *
     * @return HasMany<LeadAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(LeadAssignment::class);
    }
}
