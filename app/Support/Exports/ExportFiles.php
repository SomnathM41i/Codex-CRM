<?php

namespace App\Support\Exports;

use App\Models\DataExport;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Where export files live: the private disk, one folder per organization, random names.
 */
final class ExportFiles
{
    public static function disk(): Filesystem
    {
        return Storage::disk((string) config('crm.exports.disk'));
    }

    public static function newPath(DataExport $export, string $extension): string
    {
        return 'exports/'.$export->organization_id.'/'.Str::uuid()->toString().'.'.$extension;
    }

    public static function delete(DataExport $export): void
    {
        if ($export->file_path !== null) {
            self::disk()->delete($export->file_path);
        }
    }
}
