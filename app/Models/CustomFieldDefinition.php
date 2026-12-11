<?php

namespace App\Models;

use App\Enums\CustomFieldAccess;
use App\Enums\CustomFieldType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Organization-specific custom field (PROJECT_ARCHITECTURE.md §8).
 * key and type are immutable once values exist; fields are archived, never deleted.
 */
class CustomFieldDefinition extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'entity', 'key', 'label', 'type', 'options', 'validation', 'is_required',
        'is_filterable', 'is_importable', 'telecaller_access', 'sort_order', 'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => CustomFieldType::class,
            'telecaller_access' => CustomFieldAccess::class,
            'options' => 'array',
            'validation' => 'array',
            'is_required' => 'boolean',
            'is_filterable' => 'boolean',
            'is_importable' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    /** @param  Builder<CustomFieldDefinition>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @return HasMany<LeadCustomFieldValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(LeadCustomFieldValue::class, 'field_id');
    }
}
