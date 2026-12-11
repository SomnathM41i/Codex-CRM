<?php

namespace App\Support\Imports;

use DateInterval;
use DateTimeInterface;
use Generator;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\ReaderInterface;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Streams the first sheet of a CSV or XLSX file row by row (openspout), in constant memory.
 *
 * Every cell comes back as a trimmed UTF-8 string, so the rest of the import never sees
 * spreadsheet types:
 *  - whole numbers stored as numbers lose their ".0" (mobile numbers typed into Excel),
 *  - date cells become "Y-m-d" or "Y-m-d H:i:s",
 *  - CSV text that is not valid UTF-8 is read as Windows-1252 (Excel's "CSV" export).
 *
 * Row numbers are the ones the user sees in Excel (1 = first line). Blank rows are skipped
 * but still counted. Reading stops after MAX_CONSECUTIVE_BLANK_ROWS blank rows, so a sheet
 * that is only formatted down to row 1,048,576 is not walked to the end.
 */
final class SpreadsheetReader
{
    public const MAX_CONSECUTIVE_BLANK_ROWS = 1000;

    public const TYPES = ['csv', 'xlsx'];

    public function __construct(
        private readonly string $path,
        private readonly string $type,
        private readonly string $csvDelimiter = ',',
    ) {}

    /**
     * Guesses the CSV delimiter from the first line: comma, semicolon or tab.
     */
    public static function detectCsvDelimiter(string $path): string
    {
        $handle = fopen($path, 'r');
        $line = $handle === false ? '' : (string) fgets($handle, 65536);
        if ($handle !== false) {
            fclose($handle);
        }

        $counts = [',' => substr_count($line, ','), ';' => substr_count($line, ';'), "\t" => substr_count($line, "\t")];
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /**
     * Non-blank rows from $fromRow onwards, keyed by spreadsheet row number.
     *
     * @return Generator<int, list<string>>
     */
    public function rows(int $fromRow = 1): Generator
    {
        $reader = $this->open();

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $blankRun = 0;
                $number = 0;

                foreach ($sheet->getRowIterator() as $row) {
                    $number++;
                    /** @var Row $row */
                    $cells = $this->cells($row);

                    if ($cells === []) {
                        if (++$blankRun >= self::MAX_CONSECUTIVE_BLANK_ROWS) {
                            break;
                        }

                        continue;
                    }

                    $blankRun = 0;

                    if ($number >= $fromRow) {
                        yield $number => $cells;
                    }
                }

                break; // first sheet only
            }
        } finally {
            $reader->close();
        }
    }

    private function open(): ReaderInterface
    {
        if ($this->type === 'xlsx') {
            $options = new XlsxOptions;
            $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
            $reader = new XlsxReader($options, SharedStringsCacheFactory::forFile($this->path));
        } else {
            $options = new CsvOptions;
            $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
            $options->FIELD_DELIMITER = $this->csvDelimiter;
            $reader = new CsvReader($options);
        }

        $reader->open($this->path);

        return $reader;
    }

    /**
     * Cell values as strings, with trailing empty cells removed; [] for a blank row.
     *
     * @return list<string>
     */
    private function cells(Row $row): array
    {
        $values = array_map($this->stringify(...), $row->toArray());

        while ($values !== [] && end($values) === '') {
            array_pop($values);
        }

        return $values;
    }

    private function stringify(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('H:i:s') === '00:00:00' ? $value->format('Y-m-d') : $value->format('Y-m-d H:i:s');
        }

        if ($value instanceof DateInterval) {
            return $value->format('%H:%I:%S');
        }

        if (is_float($value)) {
            // 9876543210.0 -> "9876543210"; keep real decimals as they are
            return floor($value) === $value && abs($value) < 1e15 ? number_format($value, 0, '.', '') : (string) $value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        $string = (string) $value;
        if (! mb_check_encoding($string, 'UTF-8')) {
            $string = mb_convert_encoding($string, 'UTF-8', 'Windows-1252');
        }

        // remove a UTF-8 BOM and non-breaking spaces left by Excel
        return trim(str_replace(["\u{FEFF}", "\u{00A0}"], ['', ' '], $string));
    }
}
