<?php

namespace App\Support\Imports;

use App\Models\CustomFieldDefinition;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What a spreadsheet column can be mapped to, and the suggested mapping for a header row.
 *
 * Targets are "name", "mobile", "email", "location", "category" and "custom:{key}" for every
 * active, importable lead custom field of the current organization.
 */
final class ImportColumns
{
    public const REQUIRED = ['name', 'mobile'];

    /** Header spellings recognised for the built-in targets (compared after normalising). */
    private const SYNONYMS = [
        'name' => ['name', 'full name', 'fullname', 'customer name', 'client name', 'lead name', 'contact name', 'candidate name'],
        'mobile' => ['mobile', 'mobile number', 'mobile no', 'mobile no.', 'phone', 'phone number', 'phone no', 'contact', 'contact number', 'contact no', 'whatsapp', 'whatsapp number', 'cell', 'cell number', 'mob', 'mob no'],
        'email' => ['email', 'e-mail', 'email address', 'email id', 'mail', 'mail id'],
        'location' => ['location', 'city', 'address', 'place', 'town', 'area', 'district', 'state'],
        'category' => ['category', 'lead category', 'type', 'lead type', 'segment'],
    ];

    /** @var Collection<int, CustomFieldDefinition> */
    private Collection $customFields;

    public function __construct()
    {
        $this->customFields = CustomFieldDefinition::query()
            ->where('entity', 'lead')->active()->where('is_importable', true)
            ->orderBy('sort_order')->orderBy('label')->get();
    }

    /**
     * @return list<array{value: string, label: string, required: bool}>
     */
    public function targets(): array
    {
        $targets = [
            ['value' => 'name', 'label' => __('Name'), 'required' => true],
            ['value' => 'mobile', 'label' => __('Mobile'), 'required' => true],
            ['value' => 'email', 'label' => __('Email'), 'required' => false],
            ['value' => 'location', 'label' => __('Location'), 'required' => false],
            ['value' => 'category', 'label' => __('Category'), 'required' => false],
        ];

        foreach ($this->customFields as $field) {
            $targets[] = ['value' => 'custom:'.$field->key, 'label' => $field->label, 'required' => $field->is_required];
        }

        return $targets;
    }

    /**
     * Targets that must be mapped before rows can be validated.
     *
     * @return list<string>
     */
    public function requiredTargets(): array
    {
        return array_values(array_map(fn (array $t) => $t['value'], array_filter($this->targets(), fn (array $t) => $t['required'])));
    }

    /**
     * @return list<string>
     */
    public function targetValues(): array
    {
        return array_map(fn (array $t) => $t['value'], $this->targets());
    }

    /** @return Collection<int, CustomFieldDefinition> */
    public function customFields(): Collection
    {
        return $this->customFields;
    }

    /**
     * Suggested target per column index (null = ignore); each target is suggested at most once.
     *
     * @param  list<string>  $headers
     * @return array<int, string|null>
     */
    public function suggest(array $headers): array
    {
        $lookup = [];
        foreach (self::SYNONYMS as $target => $spellings) {
            foreach ($spellings as $spelling) {
                $lookup[self::normalise($spelling)] ??= $target;
            }
        }
        foreach ($this->customFields as $field) {
            $lookup[self::normalise($field->label)] = 'custom:'.$field->key;
            $lookup[self::normalise($field->key)] = 'custom:'.$field->key;
        }

        $used = [];
        $suggestion = [];
        foreach ($headers as $index => $header) {
            $target = $lookup[self::normalise($header)] ?? null;
            if ($target !== null && ! isset($used[$target])) {
                $used[$target] = true;
                $suggestion[$index] = $target;
            } else {
                $suggestion[$index] = null;
            }
        }

        return $suggestion;
    }

    private static function normalise(string $value): string
    {
        return Str::of($value)->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->toString();
    }
}
