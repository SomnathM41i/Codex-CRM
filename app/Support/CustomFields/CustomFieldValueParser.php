<?php

namespace App\Support\CustomFields;

use App\Enums\CustomFieldType;
use App\Models\CustomFieldDefinition;
use App\Support\Phone\PhoneNormalizer;
use DateTimeImmutable;
use Illuminate\Support\Str;

/**
 * THE validation of one custom-field value (PROJECT_ARCHITECTURE.md §8), used by imports,
 * manual lead create/edit and correction requests alike.
 *
 * parse() takes what a person typed (or a spreadsheet cell) and returns the value ready for
 * the field's typed column, or an error message. Empty input is not handled here: callers
 * decide whether an empty value clears the field or is "missing".
 */
final class CustomFieldValueParser
{
    private const DATE_FORMATS = ['Y-m-d', 'd-m-Y', 'd/m/Y', 'd.m.Y', 'j-n-Y', 'j/n/Y', 'd-M-Y', 'd M Y', 'j M Y', 'Y/m/d'];

    private const TIME_SUFFIXES = [' H:i:s', ' H:i', '\TH:i', '\TH:i:s'];

    private const TRUE_WORDS = ['1', 'yes', 'y', 'true', 't'];

    private const FALSE_WORDS = ['0', 'no', 'n', 'false', 'f'];

    public const TEXT_LIMIT = 255;

    public const TEXTAREA_LIMIT = 5000;

    public function __construct(private readonly PhoneNormalizer $phones) {}

    /**
     * True when the input counts as "no value".
     */
    public static function isEmpty(mixed $raw): bool
    {
        return $raw === null || (is_string($raw) && trim($raw) === '') || $raw === [];
    }

    /**
     * @return array{0: mixed, 1: string|null} value ready for storage, or an error
     */
    public function parse(CustomFieldDefinition $field, mixed $raw, string $defaultCountry): array
    {
        $rules = $field->validation ?? [];

        if ($field->type === CustomFieldType::Boolean && is_bool($raw)) {
            return [$raw, null];
        }
        if ($field->type === CustomFieldType::MultiSelect && is_array($raw)) {
            $raw = implode(',', array_map('strval', $raw));
        }
        if (! is_scalar($raw)) {
            return [null, __('is not a valid value.')];
        }

        $raw = trim((string) $raw);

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
                $key = self::optionKey($field, $raw);

                return $key === null ? [null, __('":value" is not one of the options.', ['value' => Str::limit($raw, 40)])] : [$key, null];

            case CustomFieldType::MultiSelect:
                $keys = [];
                foreach (preg_split('/\s*[,;|]\s*/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                    $key = self::optionKey($field, $part);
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
                $phone = $this->phones->normalize($raw, $defaultCountry);

                return $phone === null ? [null, __('not a valid phone number.')] : [$phone->e164, null];
        }
    }

    /**
     * Option key for a typed key or label (case-insensitive); archived options do not match.
     */
    public static function optionKey(CustomFieldDefinition $field, string $value): ?string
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
}
