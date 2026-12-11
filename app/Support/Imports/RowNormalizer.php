<?php

namespace App\Support\Imports;

use App\Models\CustomFieldDefinition;
use App\Models\LeadCategory;
use App\Support\CustomFields\CustomFieldValueParser;
use App\Support\Phone\PhoneNormalizer;
use Illuminate\Support\Str;

/**
 * Turns one spreadsheet row into the values of a lead, and the list of problems with it.
 *
 * Built for one import: categories and custom fields are loaded once, then normalize() is
 * called for every row. Values are always cut to the staging column widths, so even an
 * invalid row can be stored for the preview and the error report.
 */
final class RowNormalizer
{
    private CustomFieldValueParser $parser;

    /** @var array<string, int> lower-cased category name or slug => id */
    private array $categories = [];

    /** @var array<string, CustomFieldDefinition> key => field */
    private array $fields = [];

    /**
     * @param  array<int, string>  $mapping  column index => target
     */
    public function __construct(
        private readonly array $mapping,
        private readonly string $defaultCountry,
        private readonly PhoneNormalizer $phones,
        ImportColumns $columns,
    ) {
        $this->parser = new CustomFieldValueParser($phones);

        foreach (LeadCategory::query()->where('is_active', true)->get(['id', 'name', 'slug']) as $category) {
            $this->categories[mb_strtolower($category->name)] = $category->id;
            $this->categories[mb_strtolower($category->slug)] = $category->id;
        }

        foreach ($columns->customFields() as $field) {
            $this->fields[$field->key] = $field;
        }
    }

    /**
     * @param  list<string>  $cells
     * @return array{values: array<string, mixed>, errors: list<string>}
     */
    public function normalize(array $cells): array
    {
        $errors = [];
        $input = [];
        foreach ($this->mapping as $index => $target) {
            $input[$target] = trim($cells[$index] ?? '');
        }

        $name = $input['name'] ?? '';
        if ($name === '') {
            $errors[] = __('Name is missing.');
        } elseif (mb_strlen($name) > 150) {
            $errors[] = __('Name is longer than 150 characters.');
        }

        $mobileRaw = $input['mobile'] ?? '';
        $phone = $this->phones->normalize($mobileRaw, $this->defaultCountry);
        if ($mobileRaw === '') {
            $errors[] = __('Mobile is missing.');
        } elseif ($phone === null) {
            $errors[] = __('Mobile ":value" is not a valid number.', ['value' => Str::limit($mobileRaw, 40)]);
        }

        $email = mb_strtolower($input['email'] ?? '');
        if ($email !== '' && (mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            $errors[] = __('Email ":value" is not valid.', ['value' => Str::limit($email, 60)]);
        }

        $location = $input['location'] ?? '';
        if (mb_strlen($location) > 191) {
            $errors[] = __('Location is longer than 191 characters.');
        }

        $categoryId = null;
        $category = $input['category'] ?? '';
        if ($category !== '') {
            $categoryId = $this->categories[mb_strtolower($category)] ?? null;
            if ($categoryId === null) {
                $errors[] = __('Category ":value" does not exist.', ['value' => Str::limit($category, 60)]);
            }
        }

        $custom = [];
        foreach ($this->fields as $key => $field) {
            if (! array_key_exists('custom:'.$key, $input)) {
                continue;
            }

            $raw = $input['custom:'.$key];
            if ($raw === '') {
                if ($field->is_required) {
                    $errors[] = __(':field is missing.', ['field' => $field->label]);
                }

                continue;
            }

            [$value, $error] = $this->parser->parse($field, $raw, $this->defaultCountry);
            if ($error !== null) {
                $errors[] = $field->label.': '.$error;
            } else {
                $custom[$key] = $value;
            }
        }

        return [
            'values' => [
                'name' => self::cut($name, 150),
                'mobile_raw' => self::cut($mobileRaw, 40),
                'mobile_e164' => $phone?->e164,
                'mobile_country' => $phone?->country,
                'email' => $email === '' ? null : self::cut($email, 255),
                'location' => $location === '' ? null : self::cut($location, 191),
                'lead_category_id' => $categoryId,
                'custom_values' => $custom === [] ? null : $custom,
            ],
            'errors' => $errors,
        ];
    }

    private static function cut(string $value, int $length): string
    {
        return mb_substr($value, 0, $length);
    }
}
