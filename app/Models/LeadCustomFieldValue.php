<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One typed custom-field value of one lead. The value lives in the column that matches
 * the field type (CustomFieldType::valueColumn()).
 */
class LeadCustomFieldValue extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'lead_id', 'field_id', 'value_string', 'value_text', 'value_number',
        'value_date', 'value_datetime', 'value_boolean', 'value_json',
    ];

    protected function casts(): array
    {
        return [
            'value_number' => 'decimal:4',
            'value_date' => 'date',
            'value_datetime' => 'datetime',
            'value_boolean' => 'boolean',
            'value_json' => 'array',
        ];
    }

    /** The value read from the column that matches the field's type. */
    public function value(): mixed
    {
        return $this->getAttribute($this->field->type->valueColumn());
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<CustomFieldDefinition, $this> */
    public function field(): BelongsTo
    {
        return $this->belongsTo(CustomFieldDefinition::class, 'field_id');
    }
}
