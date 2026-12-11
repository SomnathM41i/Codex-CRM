<?php

namespace App\Models;

use App\Enums\PlatformRole;
use App\Enums\TeamMemberRole;
use App\Enums\UserStatus;
use App\Models\Scopes\OrganizationScope;
use App\Support\Auth\SessionTerminator;
use App\Support\Tenancy\Exceptions\TenantMismatchException;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Contracts\Role as RoleContract;
use Spatie\Permission\Traits\HasRoles;

/**
 * A person who logs in: either organization staff (organization_id set) or platform
 * staff (platform_role set) — a database CHECK constraint guarantees exactly one.
 *
 * Uses the LENIENT organization scope: unfiltered before a tenant is known (login,
 * platform screens), filtered to the current organization once one is set.
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    use HasRoles {
        getStoredRole as spatieGetStoredRole;
    }

    /**
     * organization_id, platform_role and status are deliberately NOT mass assignable:
     * they are set explicitly by Actions.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new OrganizationScope(strict: false));

        // Deactivating or removing a user signs them out everywhere, once the change is committed.
        static::updated(function (User $user): void {
            if ($user->wasChanged('status') && ! $user->isActive()) {
                $user->terminateSessionsAfterCommit();
            }
        });

        static::deleted(fn (User $user) => $user->terminateSessionsAfterCommit());
    }

    private function terminateSessionsAfterCommit(): void
    {
        $id = (int) $this->getKey();

        DB::afterCommit(fn () => app(SessionTerminator::class)->forUsers([$id]));
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'platform_role' => PlatformRole::class,
            'status' => UserStatus::class,
            'deactivated_at' => 'datetime',
            'last_login_at' => 'datetime',
            'notification_preferences' => 'array',
        ];
    }

    /**
     * Every Spatie path that resolves a role (assignRole, syncRoles, hasRole…) passes through
     * here. Refuse roles from another organization, and refuse to act while the permission
     * "team" (organization) context does not match this user — so a role can never be
     * attached across tenants.
     */
    protected function getStoredRole($role): RoleContract
    {
        $stored = $this->spatieGetStoredRole($role);

        if (! $stored instanceof Role
            || $this->organization_id === null
            || (int) $stored->organization_id !== (int) $this->organization_id
            || (int) getPermissionsTeamId() !== (int) $this->organization_id) {
            throw new TenantMismatchException("Role [{$stored->name}] does not belong to this user's organization context.");
        }

        return $stored;
    }

    public function isPlatformUser(): bool
    {
        return $this->platform_role !== null;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * All sales-team memberships, including closed ones (history).
     *
     * @return HasMany<TeamMember, $this>
     */
    public function teamMemberships(): HasMany
    {
        return $this->hasMany(TeamMember::class);
    }

    /** @return HasMany<TeamMember, $this> */
    public function activeTeamMemberships(): HasMany
    {
        return $this->teamMemberships()->whereNull('left_at');
    }

    /**
     * IDs of the sales teams this user currently manages.
     *
     * @return list<int>
     */
    public function managedTeamIds(): array
    {
        return $this->activeTeamMemberships()
            ->where('member_role', TeamMemberRole::Manager->value)
            ->pluck('team_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** The single active sales team of a telecaller (decision D), if any. */
    public function activeTelecallerTeamId(): ?int
    {
        $teamId = $this->activeTeamMemberships()
            ->where('member_role', TeamMemberRole::Telecaller->value)
            ->value('team_id');

        return $teamId === null ? null : (int) $teamId;
    }
}
