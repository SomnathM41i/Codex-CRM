<?php

namespace App\Actions\Imports;

use App\Enums\ImportStatus;
use App\Models\LeadImport;
use App\Models\LeadSource;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Imports\SpreadsheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Step 1 of an import: keep the file on the private disk and read its header row and a
 * few sample rows (fast even for large files: the reader streams). Rows are validated later
 * by a queued job, after the user has mapped the columns.
 */
final class UploadImport
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{import: LeadImport, earlier: LeadImport|null} earlier = same file uploaded before
     */
    public function handle(User $uploader, UploadedFile $file): array
    {
        $type = strtolower($file->getClientOriginalExtension());
        $this->assertReadable($file, $type);

        $disk = Storage::disk(config('crm.imports.disk'));
        $directory = 'imports/'.$uploader->organization_id;
        $path = $disk->putFileAs($directory, $file, Str::uuid()->toString().'.'.$type);
        if ($path === false) {
            throw ValidationException::withMessages(['file' => __('The file could not be stored. Please try again.')]);
        }

        try {
            $delimiter = $type === 'csv' ? SpreadsheetReader::detectCsvDelimiter($disk->path($path)) : null;
            [$headerRow, $headers, $sample] = $this->preview($disk->path($path), $type, $delimiter ?? ',');
        } catch (Throwable $e) {
            $disk->delete($path);
            if ($e instanceof ValidationException) {
                throw $e;
            }
            report($e);

            throw ValidationException::withMessages(['file' => __('This file could not be read. Save it again as .xlsx or .csv (UTF-8) and retry.')]);
        }

        $hash = (string) hash_file('sha256', $disk->path($path));

        $earlier = LeadImport::query()
            ->where('file_hash', $hash)
            ->whereNotIn('status', [ImportStatus::Cancelled->value, ImportStatus::Failed->value])
            ->latest('id')->first();

        $import = DB::transaction(function () use ($uploader, $file, $path, $hash, $type, $delimiter, $headerRow, $headers, $sample) {
            $import = new LeadImport([
                'original_filename' => Str::limit($file->getClientOriginalName(), 250, ''),
                'stored_path' => $path,
                'file_hash' => $hash,
                'file_type' => $type,
                'csv_delimiter' => $delimiter,
                'status' => ImportStatus::Mapping,
                'headers' => ['row' => $headerRow, 'columns' => $headers],
                'sample_rows' => $sample,
                'lead_source_id' => LeadSource::query()->where('slug', LeadSource::CSV_IMPORT)->value('id'),
            ]);
            $import->uploaded_by = $uploader->id;
            $import->save();

            $this->audit->record('import.uploaded', $import, [], [
                'file' => $import->original_filename, 'type' => $type, 'columns' => count($headers),
            ]);

            return $import;
        });

        return ['import' => $import, 'earlier' => $earlier];
    }

    private function assertReadable(UploadedFile $file, string $type): void
    {
        $path = (string) $file->getRealPath();

        $valid = match ($type) {
            'xlsx' => $this->looksLikeXlsx($path),
            'csv' => $this->looksLikeText($path),
            default => false,
        };

        if (! $valid) {
            throw ValidationException::withMessages(['file' => __('This does not look like a valid :type file.', ['type' => strtoupper($type)])]);
        }
    }

    private function looksLikeXlsx(string $path): bool
    {
        $zip = new \ZipArchive;
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return false;
        }
        $ok = $zip->locateName('xl/workbook.xml') !== false;
        $zip->close();

        return $ok;
    }

    private function looksLikeText(string $path): bool
    {
        $head = (string) file_get_contents($path, false, null, 0, 8192);

        return $head !== '' && ! str_contains($head, "\0");
    }

    /**
     * @return array{0: int, 1: list<string>, 2: list<list<string>>}
     */
    private function preview(string $path, string $type, string $delimiter): array
    {
        $headerRow = null;
        $headers = [];
        $sample = [];
        $limit = (int) config('crm.imports.sample_rows');

        foreach ((new SpreadsheetReader($path, $type, $delimiter))->rows() as $number => $cells) {
            if ($headerRow === null) {
                $headerRow = $number;
                foreach ($cells as $index => $name) {
                    $headers[] = $name === '' ? __('Column :n', ['n' => $index + 1]) : Str::limit($name, 100, '');
                }

                continue;
            }

            $sample[] = array_map(fn (string $v) => Str::limit($v, 100), $cells);
            if (count($sample) >= $limit) {
                break;
            }
        }

        if ($headerRow === null) {
            throw ValidationException::withMessages(['file' => __('The file is empty.')]);
        }

        // Data cells further right than the header still need a column to be mapped to.
        $width = max([count($headers), ...array_map('count', $sample)]);
        for ($i = count($headers); $i < $width; $i++) {
            $headers[] = __('Column :n', ['n' => $i + 1]);
        }

        if ($sample === []) {
            throw ValidationException::withMessages(['file' => __('The file has a header row but no data rows.')]);
        }

        return [$headerRow, $headers, $sample];
    }
}
