<?php

namespace App\Models;

use Database\Factories\BusinessTypeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Platform-level business type (Matrimony, E-commerce, Other…). Not tenant data.
 */
class BusinessType extends Model
{
    /** @use HasFactory<BusinessTypeFactory> */
    use HasFactory;

    protected $fillable = ['name', 'slug', 'description', 'default_custom_fields', 'is_active'];

    protected function casts(): array
    {
        return [
            'default_custom_fields' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Organization, $this> */
    public function organizations(): HasMany
    {
        return $this->hasMany(Organization::class);
    }
}
