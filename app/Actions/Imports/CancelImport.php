<?php

namespace App\Actions\Imports;

use App\Enums\ImportStatus;
use App\Models\LeadImport;
use App\Support\Audit\AuditLogger;
use App\Support\Imports\ImportFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels an import before any lead was created: staged rows and the file are removed.
 * A running validation job sees the new status at its next chunk and stops.
 */
final class CancelImport
{
    public const CANCELLABLE = [ImportStatus::Mapping, ImportStatus::Validating, ImportStatus::Ready];

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(LeadImport $import): void
    {
        DB::transaction(function () use ($import) {
            $locked = LeadImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, self::CANCELLABLE, true)) {
                throw ValidationException::withMessages(['import' => __('This import can no longer be cancelled.')]);
            }

            $from = $locked->status->value;
            $locked->rows()->delete();
            $locked->fill(['status' => ImportStatus::Cancelled, 'completed_at' => now()])->save();

            $this->audit->record('import.cancelled', $locked, ['status' => $from], ['status' => ImportStatus::Cancelled->value]);

            $import->setRawAttributes($locked->getAttributes(), true);
        });

        ImportFiles::delete($import);
    }
}
