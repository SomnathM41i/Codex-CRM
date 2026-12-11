<?php

namespace App\Jobs\Imports;

use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Models\LeadImport;
use App\Models\Organization;
use App\Support\Imports\ImportColumns;
use App\Support\Imports\ImportFiles;
use App\Support\Imports\RowNormalizer;
use App\Support\Imports\SpreadsheetReader;
use App\Support\Phone\PhoneNormalizer;
use Illuminate\Support\Facades\DB;

/**
 * Validates an import's rows in two phases.
 *
 * 1. Prepare (one pass): the spreadsheet is streamed once into a plain internal CSV, which
 *    also counts the rows and enforces the row limit. Spreadsheet readers cannot jump to a
 *    position, so this is the only pass over the original file (about 30–40 s for a
 *    100k-row XLSX on shared hosting, a few seconds for CSV).
 * 2. Stage (chunked): the internal CSV is read from a saved byte offset, rows are normalized
 *    and stored in lead_import_rows as valid or invalid. Each chunk is written together with
 *    the new offset, so a job resumes with one fseek. At the end, duplicates are marked
 *    (within the file, then against existing leads, deleted ones included) and the import
 *    becomes "ready" for the preview.
 */
class StageImportRows extends ImportJob
{
    private const CSV_ESCAPE = ''; // RFC 4180: quotes are doubled, no backslash escaping

    protected function work(float $deadline): bool
    {
        $import = LeadImport::query()->find($this->importId);
        if ($import === null || $import->status !== ImportStatus::Validating) {
            return false;
        }

        if ($import->prepared_path === null) {
            return $this->prepare($import);
        }

        return $this->stage($import, $deadline);
    }

    private function prepare(LeadImport $import): bool
    {
        $relative = ImportFiles::preparedPathFor($import);
        $out = fopen(ImportFiles::path($relative), 'w');
        if ($out === false) {
            throw new \RuntimeException('Cannot write the prepared import file.');
        }

        $maxRows = (int) config('crm.imports.max_rows');
        $reader = new SpreadsheetReader(ImportFiles::path($import->stored_path), $import->file_type, $import->csv_delimiter ?? ',');
        $count = 0;

        try {
            foreach ($reader->rows((int) ($import->headers['row'] ?? 1) + 1) as $number => $cells) {
                if (++$count > $maxRows) {
                    fclose($out);
                    $out = null;
                    ImportFiles::disk()->delete($relative);
                    $this->markFailed($import, __('The file has more than :max data rows. Split it into smaller files and import them one by one.', ['max' => number_format($maxRows)]));

                    return false;
                }

                fputcsv($out, [$number, ...$cells], ',', '"', self::CSV_ESCAPE);
            }
        } finally {
            if ($out !== null) {
                fclose($out);
            }
        }

        $saved = DB::transaction(function () use ($import, $relative, $count) {
            $locked = LeadImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ImportStatus::Validating) {
                return false;
            }

            $locked->fill(['prepared_path' => $relative, 'prepared_offset' => 0, 'last_processed_row' => 0, 'total_rows' => $count])->save();

            return true;
        });

        if (! $saved) {
            ImportFiles::disk()->delete($relative);
        }

        return $saved;
    }

    private function stage(LeadImport $import, float $deadline): bool
    {
        $organization = Organization::query()->findOrFail($this->organizationId);
        $normalizer = new RowNormalizer(
            array_map('strval', $import->column_mapping['columns'] ?? []),
            (string) ($organization->default_country ?: config('crm.defaults.country')),
            app(PhoneNormalizer::class),
            new ImportColumns,
        );

        $handle = fopen(ImportFiles::path((string) $import->prepared_path), 'r');
        if ($handle === false) {
            throw new \RuntimeException('Cannot read the prepared import file.');
        }

        try {
            fseek($handle, (int) $import->prepared_offset);
            $chunkSize = (int) config('crm.imports.chunk_size');
            $buffer = [];
            $number = 0;

            while (($line = fgetcsv($handle, null, ',', '"', self::CSV_ESCAPE)) !== false) {
                $number = (int) array_shift($line);
                $cells = array_map('strval', $line);
                $result = $normalizer->normalize($cells);

                $buffer[] = [
                    'organization_id' => $this->organizationId,
                    'lead_import_id' => $import->id,
                    'row_number' => $number,
                    'raw_data' => json_encode($cells, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                    ...$result['values'],
                    'custom_values' => $result['values']['custom_values'] === null ? null : json_encode($result['values']['custom_values'], JSON_UNESCAPED_UNICODE),
                    'status' => $result['errors'] === [] ? ImportRowStatus::Valid->value : ImportRowStatus::Invalid->value,
                    'errors' => $result['errors'] === [] ? null : json_encode($result['errors'], JSON_UNESCAPED_UNICODE),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                if (count($buffer) >= $chunkSize) {
                    if (! $this->flush($import, $buffer, $number, (int) ftell($handle))) {
                        return false;
                    }
                    $buffer = [];

                    if (microtime(true) >= $deadline) {
                        return true;
                    }
                }
            }

            if ($buffer !== [] && ! $this->flush($import, $buffer, $number, (int) ftell($handle))) {
                return false;
            }
        } finally {
            fclose($handle);
        }

        $this->finish($import);

        return false;
    }

    /**
     * Stores one chunk and the resume point together. Returns false when the import was
     * cancelled meanwhile.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function flush(LeadImport $import, array $rows, int $lastRow, int $offset): bool
    {
        return DB::transaction(function () use ($import, $rows, $lastRow, $offset) {
            $locked = LeadImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ImportStatus::Validating) {
                return false;
            }

            DB::table('lead_import_rows')->insertOrIgnore($rows);
            $locked->fill(['last_processed_row' => $lastRow, 'prepared_offset' => $offset])->save();
            $import->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    private function finish(LeadImport $import): void
    {
        DB::transaction(function () use ($import) {
            $locked = LeadImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ImportStatus::Validating) {
                return;
            }

            $valid = ImportRowStatus::Valid->value;

            // Same mobile twice in the file: the first valid row wins.
            DB::update(<<<'SQL'
                UPDATE lead_import_rows r
                JOIN (
                    SELECT mobile_e164, MIN(`row_number`) AS first_row
                    FROM lead_import_rows
                    WHERE lead_import_id = ? AND status = ?
                    GROUP BY mobile_e164
                    HAVING COUNT(*) > 1
                ) d ON d.mobile_e164 = r.mobile_e164
                SET r.status = ?, r.errors = JSON_ARRAY(CONCAT('Same mobile as row ', d.first_row, '.'))
                WHERE r.lead_import_id = ? AND r.status = ? AND r.`row_number` > d.first_row
                SQL, [$locked->id, $valid, ImportRowStatus::DuplicateInFile->value, $locked->id, $valid]);

            // Already a lead in this organization (deleted leads count too).
            DB::update(<<<'SQL'
                UPDATE lead_import_rows r
                JOIN leads l ON l.organization_id = r.organization_id AND l.mobile_e164 = r.mobile_e164
                SET r.status = ?, r.lead_id = l.id, r.errors = JSON_ARRAY('A lead with this mobile already exists.')
                WHERE r.lead_import_id = ? AND r.status = ?
                SQL, [ImportRowStatus::DuplicateExisting->value, $locked->id, $valid]);

            $counts = DB::table('lead_import_rows')->where('lead_import_id', $locked->id)
                ->selectRaw('status, COUNT(*) AS c')->groupBy('status')->pluck('c', 'status')->map(fn ($c) => (int) $c);

            $locked->fill([
                'status' => ImportStatus::Ready,
                'valid_rows' => $counts[ImportRowStatus::Valid->value] ?? 0,
                'invalid_count' => $counts[ImportRowStatus::Invalid->value] ?? 0,
                'duplicate_in_file_count' => $counts[ImportRowStatus::DuplicateInFile->value] ?? 0,
                'duplicate_existing_count' => $counts[ImportRowStatus::DuplicateExisting->value] ?? 0,
            ])->save();
        });
    }
}
