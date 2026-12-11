<?php

namespace App\Actions\CustomFields;

use App\Enums\CustomFieldAccess;
use App\Enums\CustomFieldType;
use App\Models\CustomFieldDefinition;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a custom field definition (PROJECT_ARCHITECTURE.md §8).
 *
 *  - key and type cannot change once any lead has a value for the field.
 *  - Select options keep their key forever; an option removed in the form is archived, not
 *    deleted, so existing values still display. At least one active option is required.
 *  - Validation limits: min/max for number and decimal, max_length for text and textarea.
 */
final class SaveCustomField
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, ?CustomFieldDefinition $field, array $data): CustomFieldDefinition
    {
        $isNew = $field === null;
        $type = CustomFieldType::from($data['type']);
        $key = $isNew ? ($data['key'] ?: Str::snake(Str::ascii($data['label']))) : $field->key;

        if (! $isNew && ($type !== $field->type || ($data['key'] ?? $field->key) !== $field->key) && $field->values()->exists()) {
            throw ValidationException::withMessages(['type' => __('Leads already have values for this field, so its key and type cannot change.')]);
        }

        if (! $isNew && ($data['key'] ?? null)) {
            $key = $data['key'];
        }

        return DB::transaction(function () use ($actor, $field, $data, $type, $key, $isNew) {
            $field ??= new CustomFieldDefinition(['entity' => 'lead']);
            $field->fill([
                'key' => $key,
                'label' => $data['label'],
                'type' => $type,
                'options' => $type->hasOptions() ? $this->mergeOptions($field->options ?? [], $data['options'] ?? []) : null,
                'validation' => $this->validationFor($type, $data['validation'] ?? []),
                'is_required' => (bool) ($data['is_required'] ?? false),
                'is_filterable' => (bool) ($data['is_filterable'] ?? false),
                'is_importable' => (bool) ($data['is_importable'] ?? true),
                'telecaller_access' => CustomFieldAccess::from($data['telecaller_access'] ?? CustomFieldAccess::Read->value),
                'sort_order' => (int) ($data['sort_order'] ?? 0),
            ]);

            if ($isNew) {
                $field->created_by = $actor->getKey();
            }

            [$old, $new] = AuditLogger::changes($field);
            $field->save();

            if ($isNew || $new !== []) {
                $this->audit->record($isNew ? 'custom_field.created' : 'custom_field.updated', $field, $isNew ? [] : $old, $new);
            }

            return $field;
        });
    }

    public function setArchived(CustomFieldDefinition $field, bool $archived): void
    {
        if ($archived === ($field->archived_at !== null)) {
            return;
        }

        $field->archived_at = $archived ? now() : null;
        $field->save();

        $this->audit->record($archived ? 'custom_field.archived' : 'custom_field.restored', $field, [], ['key' => $field->key]);
    }

    /**
     * @param  list<array{key: string, label: string, archived?: bool}>  $existing
     * @param  list<array{key?: string|null, label: string, archived?: bool}>  $submitted
     * @return list<array{key: string, label: string, archived: bool}>
     */
    private function mergeOptions(array $existing, array $submitted): array
    {
        $existingByKey = collect($existing)->keyBy('key');
        $result = [];

        foreach ($submitted as $option) {
            $label = trim((string) $option['label']);
            $key = ($option['key'] ?? null) ?: Str::snake(Str::ascii($label));

            if ($label === '' || isset($result[$key])) {
                continue;
            }

            $result[$key] = ['key' => $key, 'label' => $label, 'archived' => (bool) ($option['archived'] ?? false)];
        }

        // Options that disappeared from the form are archived, never dropped.
        foreach ($existingByKey as $key => $option) {
            if (! isset($result[$key])) {
                $result[$key] = ['key' => $key, 'label' => $option['label'], 'archived' => true];
            }
        }

        if (collect($result)->where('archived', false)->isEmpty()) {
            throw ValidationException::withMessages(['options' => __('Add at least one active option.')]);
        }

        return array_values($result);
    }

    /**
     * @param  array<string, mixed>  $validation
     * @return array<string, int|float>|null
     */
    private function validationFor(CustomFieldType $type, array $validation): ?array
    {
        $allowed = match ($type) {
            CustomFieldType::Number, CustomFieldType::Decimal => ['min', 'max'],
            CustomFieldType::Text, CustomFieldType::Textarea => ['max_length'],
            default => [],
        };

        $rules = [];
        foreach ($allowed as $rule) {
            if (isset($validation[$rule]) && $validation[$rule] !== '' && is_numeric($validation[$rule])) {
                $rules[$rule] = $rule === 'max_length' ? (int) $validation[$rule] : $validation[$rule] + 0;
            }
        }

        if (isset($rules['min'], $rules['max']) && $rules['min'] > $rules['max']) {
            throw ValidationException::withMessages(['validation.max' => __('Maximum must be greater than or equal to the minimum.')]);
        }

        return $rules === [] ? null : $rules;
    }
}
