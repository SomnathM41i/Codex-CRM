<?php

namespace App\Support\Imports;

use App\Models\LeadImport;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Where an import's files live on the private disk, and their removal when the import ends
 * (completed, cancelled or failed): customer data is not kept in files longer than needed.
 */
final class ImportFiles
{
    public static function disk(): Filesystem
    {
        return Storage::disk(config('crm.imports.disk'));
    }

    public static function path(string $relative): string
    {
        return Storage::disk(config('crm.imports.disk'))->path($relative);
    }

    /** The internal CSV the validation jobs read: "row number, cell, cell, …" per line. */
    public static function preparedPathFor(LeadImport $import): string
    {
        return preg_replace('/\.[a-z]+$/', '', $import->stored_path).'.rows.csv';
    }

    public static function delete(LeadImport $import): void
    {
        self::disk()->delete(array_filter([$import->stored_path, $import->prepared_path, self::preparedPathFor($import)]));
    }
}
