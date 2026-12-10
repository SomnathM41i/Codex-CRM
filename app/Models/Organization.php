<?php

namespace App\Models;

use App\Enums\OrganizationStatus;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;

/**
 * A tenant (client company). Organizations are platform data: this model is not itself
 * tenant-scoped; platform screens access it through explicit platform queries/policies.
 */
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'business_type_id', 'name', 'code', 'email', 'phone', 'address',
        'timezone', 'default_country', 'settings',
    ];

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
