<?php

namespace App\Models;

use App\Enums\LeadStage;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Organization-configurable lead status, mapped to a fixed stage (open/won/lost) that
 * drives business logic. System statuses (New, Converted, Lost) cannot be deleted.
 */
class LeadStatus extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = ['name', 'slug', 'stage', 'is_system', 'is_default', 'color', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'stage' => LeadStage::class,
            'is_system' => 'boolean',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @param  Builder<LeadStatus>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }
}
