<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/**
 * Supported custom field types and the typed value column each one is stored in
 * (lead_custom_field_values, PROJECT_ARCHITECTURE.md §8).
 */
enum CustomFieldType: string
{
    use EnumHelpers;

    case Text = 'text';
    case Textarea = 'textarea';
    case Number = 'number';
    case Decimal = 'decimal';
    case Date = 'date';
    case Datetime = 'datetime';
    case Boolean = 'boolean';
    case Select = 'select';
    case MultiSelect = 'multi_select';
    case Email = 'email';
    case Url = 'url';
    case Phone = 'phone';

    public function valueColumn(): string
    {
        return match ($this) {
            self::Text, self::Email, self::Url, self::Phone, self::Select => 'value_string',
            self::Textarea => 'value_text',
            self::Number, self::Decimal => 'value_number',
            self::Date => 'value_date',
            self::Datetime => 'value_datetime',
            self::Boolean => 'value_boolean',
            self::MultiSelect => 'value_json',
        };
    }

    public function hasOptions(): bool
    {
        return $this === self::Select || $this === self::MultiSelect;
    }
}
