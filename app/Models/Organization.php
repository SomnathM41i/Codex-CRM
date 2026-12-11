<?php

namespace App\Models;

use App\Enums\OrganizationStatus;
use App\Support\Auth\SessionTerminator;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * A tenant (client company). Organizations are platform data: this model is not itself
 * tenant-scoped; platform screens access it through explicit platform queries/policies.
 */
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    use SoftDeletes;

    /** code and business_type_id are set once by CreateOrganization and never mass assigned. */
    protected $fillable = [
        'name', 'email', 'phone', 'address', 'timezone', 'default_country', 'settings',
    ];

    protected static function booted(): void
    {
        // Suspending, terminating or removing an organization signs all of its users out.
        static::updated(function (Organization $organization): void {
            if ($organization->wasChanged('status') && ! $organization->isActive()) {
                $organization->terminateUserSessionsAfterCommit();
            }
        });

        static::deleted(fn (Organization $organization) => $organization->terminateUserSessionsAfterCommit());
    }

    private function terminateUserSessionsAfterCommit(): void
    {
        $organizationId = (int) $this->getKey();

        DB::afterCommit(function () use ($organizationId): void {
            // Explicit organization filter, independent of whatever tenant context is current.
            $userIds = DB::table('users')->where('organization_id', $organizationId)->pluck('id')
                ->map(fn ($id) => (int) $id)->values()->all();

            app(SessionTerminator::class)->forUsers($userIds);
        });
    }

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'status' => OrganizationStatus::class,
            'suspended_at' => 'datetime',
            'terminated_at' => 'datetime',
            'purge_after' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === OrganizationStatus::Active;
    }

    /**
     * Organization setting with fallback to the platform default in config/crm.php.
     */
    public function setting(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->settings ?? [], $key, config("crm.organization_defaults.{$key}", $default));
    }

    /** @return BelongsTo<BusinessType, $this> */
    public function businessType(): BelongsTo
    {
        return $this->belongsTo(BusinessType::class);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<Role, $this> */
    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    /** @return HasMany<Team, $this> */
    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /** @return HasMany<LeadStatus, $this> */
    public function leadStatuses(): HasMany
    {
        return $this->hasMany(LeadStatus::class);
    }

    /** @return HasMany<LeadSource, $this> */
    public function leadSources(): HasMany
    {
        return $this->hasMany(LeadSource::class);
    }

    /** @return HasMany<LeadCategory, $this> */
    public function leadCategories(): HasMany
    {
        return $this->hasMany(LeadCategory::class);
    }

    /** @return HasMany<CustomFieldDefinition, $this> */
    public function customFieldDefinitions(): HasMany
    {
        return $this->hasMany(CustomFieldDefinition::class);
    }
}
