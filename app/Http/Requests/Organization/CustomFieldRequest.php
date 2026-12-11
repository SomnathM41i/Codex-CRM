<?php

namespace App\Http\Requests\Organization;

use App\Enums\CustomFieldAccess;
use App\Enums\CustomFieldType;
use App\Models\CustomFieldDefinition;
use App\Rules\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CustomFieldRequest extends FormRequest
{
    /** Keys that would clash with built-in lead columns in imports and filters. */
    private const RESERVED_KEYS = [
        'id', 'name', 'mobile', 'mobile_e164', 'email', 'location', 'status', 'source', 'category',
        'temperature', 'created_at', 'updated_at', 'organization_id',
    ];

    protected function prepareForValidation(): void
    {
        $key = trim((string) $this->input('key'));

        if ($key === '' && $this->route('field') === null) {
            $key = Str::snake(Str::ascii((string) $this->input('label')));
        }

        $this->merge(['key' => $key === '' ? null : $key]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $field = $this->route('field');
        $type = CustomFieldType::tryFrom((string) $this->input('type'));

        return [
            'label' => ['required', 'string', 'max:100'],
            'key' => [
                $field instanceof CustomFieldDefinition ? 'nullable' : 'required',
                'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/', Rule::notIn(self::RESERVED_KEYS),
                TenantRule::unique('custom_field_definitions', 'key')
                    ->where('entity', 'lead')
                    ->ignore($field instanceof CustomFieldDefinition ? $field->getKey() : null),
            ],
            'type' => ['required', Rule::enum(CustomFieldType::class)],
            'options' => [$type?->hasOptions() ? 'required' : 'nullable', 'array', 'max:200'],
            'options.*.key' => ['nullable', 'string', 'max:60'],
            'options.*.label' => ['required', 'string', 'max:100'],
            'options.*.archived' => ['boolean'],
            'validation' => ['nullable', 'array'],
            'validation.min' => ['nullable', 'numeric'],
            'validation.max' => ['nullable', 'numeric'],
            'validation.max_length' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'is_required' => ['boolean'],
            'is_filterable' => ['boolean'],
            'is_importable' => ['boolean'],
            'telecaller_access' => ['required', Rule::enum(CustomFieldAccess::class)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['key.regex' => __('The key must start with a letter and contain only lowercase letters, numbers and underscores.')];
    }
}
