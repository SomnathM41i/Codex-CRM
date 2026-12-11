<?php

namespace App\Support\Imports;

use App\Enums\CustomFieldType;
use App\Models\CustomFieldDefinition;
use App\Models\LeadCategory;
use App\Support\Phone\PhoneNormalizer;
use DateTimeImmutable;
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
    private const DATE_FORMATS = ['Y-m-d', 'd-m-Y', 'd/m/Y', 'd.m.Y', 'j-n-Y', 'j/n/Y', 'd-M-Y', 'd M Y', 'j M Y', 'Y/m/d'];

    private const TIME_SUFFIXES = [' H:i:s', ' H:i'];

    private const TRUE_WORDS = ['1', 'yes', 'y', 'true', 't'];

    private const FALSE_WORDS = ['0', 'no', 'n', 'false', 'f'];

    private const TEXT_LIMIT = 255;

    private const TEXTAREA_LIMIT = 5000;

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

            [$value, $error] = $this->customValue($field, $raw);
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

    /**
     * @return array{0: mixed, 1: string|null} value ready for storage, or an error
     */
    private function customValue(CustomFieldDefinition $field, string $raw): array
    {
        $rules = $field->validation ?? [];

        switch ($field->type) {
            case CustomFieldType::Text:
            case CustomFieldType::Textarea:
                $limit = (int) ($rules['max_length'] ?? ($field->type === CustomFieldType::Text ? self::TEXT_LIMIT : self::TEXTAREA_LIMIT));

                return mb_strlen($raw) > $limit ? [null, __('longer than :n characters.', ['n' => $limit])] : [$raw, null];

            case CustomFieldType::Number:
            case CustomFieldType::Decimal:
                $number = str_replace([',', ' '], '', $raw);
                $pattern = $field->type === CustomFieldType::Number ? '/^-?\d+$/' : '/^-?\d+(\.\d+)?$/';
                if (! preg_match($pattern, $number) || abs((float) $number) >= 1e14) {
                    return [null, __('":value" is not a valid :type.', ['value' => Str::limit($raw, 30), 'type' => $field->type === CustomFieldType::Number ? __('whole number') : __('number')])];
                }
                if (isset($rules['min']) && (float) $number < (float) $rules['min']) {
                    return [null, __('must be at least :n.', ['n' => $rules['min']])];
                }
                if (isset($rules['max']) && (float) $number > (float) $rules['max']) {
                    return [null, __('must be at most :n.', ['n' => $rules['max']])];
                }

                return [$field->type === CustomFieldType::Number ? (int) $number : (float) $number, null];

            case CustomFieldType::Date:
                $date = self::parseDate($raw, self::DATE_FORMATS);

                return $date === null ? [null, __('":value" is not a date (use DD/MM/YYYY or YYYY-MM-DD).', ['value' => Str::limit($raw, 30)])] : [$date->format('Y-m-d'), null];

            case CustomFieldType::Datetime:
                $formats = [];
                foreach (self::DATE_FORMATS as $format) {
                    foreach (self::TIME_SUFFIXES as $suffix) {
                        $formats[] = $format.$suffix;
                    }
                    $formats[] = $format;
                }
                $date = self::parseDate($raw, $formats);

                return $date === null ? [null, __('":value" is not a date and time.', ['value' => Str::limit($raw, 30)])] : [$date->format('Y-m-d H:i:s'), null];

            case CustomFieldType::Boolean:
                $word = mb_strtolower($raw);
                if (in_array($word, self::TRUE_WORDS, true)) {
                    return [true, null];
                }
                if (in_array($word, self::FALSE_WORDS, true)) {
                    return [false, null];
                }

                return [null, __('use Yes or No.')];

            case CustomFieldType::Select:
                $key = $this->optionKey($field, $raw);

                return $key === null ? [null, __('":value" is not one of the options.', ['value' => Str::limit($raw, 40)])] : [$key, null];

            case CustomFieldType::MultiSelect:
                $keys = [];
                foreach (preg_split('/\s*[,;|]\s*/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                    $key = $this->optionKey($field, $part);
                    if ($key === null) {
                        return [null, __('":value" is not one of the options.', ['value' => Str::limit($part, 40)])];
                    }
                    $keys[$key] = true;
                }

                return [array_keys($keys), null];

            case CustomFieldType::Email:
                $email = mb_strtolower($raw);

                return mb_strlen($email) <= 255 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? [$email, null] : [null, __('not a valid email.')];

            case CustomFieldType::Url:
                return mb_strlen($raw) <= 255 && filter_var($raw, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', $raw) ? [$raw, null] : [null, __('not a valid web address.')];

            case CustomFieldType::Phone:
                $phone = $this->phones->normalize($raw, $this->defaultCountry);

                return $phone === null ? [null, __('not a valid phone number.')] : [$phone->e164, null];
        }
    }

    private function optionKey(CustomFieldDefinition $field, string $value): ?string
    {
        $needle = mb_strtolower(trim($value));
        foreach ($field->options ?? [] as $option) {
            if (! empty($option['archived'])) {
                continue;
            }
            if (mb_strtolower((string) $option['key']) === $needle || mb_strtolower((string) $option['label']) === $needle) {
                return (string) $option['key'];
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $formats
     */
    private static function parseDate(string $value, array $formats): ?DateTimeImmutable
    {
        // A date cell without a date format reaches us as Excel's serial day number (1900 system).
        if (preg_match('/^\d{2,7}(\.\d+)?$/', $value) === 1 && (float) $value > 60 && (float) $value < 2958466) {
            $seconds = (int) round(((float) $value - floor((float) $value)) * 86400);

            return (new DateTimeImmutable('1899-12-30'))->modify('+'.(int) floor((float) $value).' days')->modify('+'.$seconds.' seconds');
        }

        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
            $problems = DateTimeImmutable::getLastErrors();
            if ($date !== false && ($problems === false || ($problems['warning_count'] === 0 && $problems['error_count'] === 0))) {
                return $date;
            }
        }

        return null;
    }

    private static function cut(string $value, int $length): string
    {
        return mb_substr($value, 0, $length);
    }
}
