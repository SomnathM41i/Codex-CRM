<?php

namespace App\Support\CustomFields;

use App\Enums\CustomFieldType;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadCustomFieldValue;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Reads and writes a lead's custom-field values in their typed columns, and turns stored
 * values into text for people (option labels, Yes/No, dates).
 */
final class LeadCustomValues
{
    /**
     * Stored values of one lead, keyed by field id.
     *
     * @return Collection<int, LeadCustomFieldValue>
     */
    public function of(Lead $lead): Collection
    {
        return LeadCustomFieldValue::query()->where('lead_id', $lead->id)->get()->keyBy('field_id');
    }

    /**
     * The value as stored (for forms): string, number, bool, list of keys, or null.
     */
    public static function raw(CustomFieldDefinition $field, ?LeadCustomFieldValue $value): mixed
    {
        if ($value === null) {
            return null;
        }

        $stored = $value->getAttribute($field->type->valueColumn());

        return match ($field->type) {
            CustomFieldType::Date => $stored?->format('Y-m-d'),
            CustomFieldType::Datetime => $stored?->format('Y-m-d\TH:i'),
            CustomFieldType::Number => $stored === null ? null : (int) $stored,
            CustomFieldType::Decimal => $stored === null ? null : (float) $stored,
            default => $stored,
        };
    }

    /**
     * Human text for a value in storage form (as returned by raw() or the parser).
     */
    public static function display(CustomFieldDefinition $field, mixed $value): ?string
    {
        if ($value === null || $value === [] || $value === '') {
            return null;
        }

        $labels = collect($field->options ?? [])->mapWithKeys(fn (array $o) => [(string) $o['key'] => (string) $o['label']]);

        return match ($field->type) {
            CustomFieldType::Boolean => $value ? __('Yes') : __('No'),
            CustomFieldType::Select => $labels[(string) $value] ?? (string) $value,
            CustomFieldType::MultiSelect => implode(', ', array_map(fn ($key) => $labels[(string) $key] ?? (string) $key, (array) $value)),
            CustomFieldType::Date => Carbon::parse((string) $value)->format('d M Y'),
            CustomFieldType::Datetime => Carbon::parse((string) $value)->format('d M Y, H:i'),
            CustomFieldType::Decimal => rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.'),
            default => (string) $value,
        };
    }

    /**
     * Sets (or clears, with null) one value. Returns [old, new] as display text when it
     * changed, null when it did not.
     *
     * @return array{0: string|null, 1: string|null}|null
     */
    public function set(Lead $lead, CustomFieldDefinition $field, mixed $value, ?LeadCustomFieldValue $current): ?array
    {
        $old = self::raw($field, $current);
        $new = $value;

        if ($field->type === CustomFieldType::Datetime && is_string($new)) {
            $new = Carbon::parse($new)->format('Y-m-d\TH:i');
        }
        if (self::same($old, $new)) {
            return null;
        }

        if ($value === null) {
            $current?->delete();
        } else {
            $record = $current ?? new LeadCustomFieldValue(['lead_id' => $lead->id, 'field_id' => $field->id]);
            $record->setAttribute($field->type->valueColumn(), $value);
            $record->save();
        }

        return [self::display($field, $old), self::display($field, $value)];
    }

    private static function same(mixed $a, mixed $b): bool
    {
        if (is_array($a) || is_array($b)) {
            $a = (array) $a;
            $b = (array) $b;
            sort($a);
            sort($b);

            return $a === $b;
        }
        if (is_numeric($a) && is_numeric($b)) {
            return (float) $a === (float) $b;
        }

        return $a === $b;
    }
}
