<?php

namespace App\Actions\Imports;

use App\Enums\ImportStatus;
use App\Jobs\Imports\ImportLeadRows;
use App\Models\LeadImport;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Step 3: the user has seen the preview and starts the import. The row lock makes a
 * double click start it only once.
 */
final class ConfirmImport
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(LeadImport $import): void
    {
        DB::transaction(function () use ($import) {
            $locked = LeadImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ImportStatus::Ready) {
                throw ValidationException::withMessages(['import' => __('This import is not waiting for confirmation.')]);
            }
            if ($locked->valid_rows === 0) {
                throw ValidationException::withMessages(['import' => __('There are no valid rows to import.')]);
            }

            $locked->fill([
                'status' => ImportStatus::Importing,
                'last_processed_row' => 0,
                'started_at' => now(),
            ])->save();

            $this->audit->record('import.started', $locked, [], ['valid_rows' => $locked->valid_rows]);

            ImportLeadRows::dispatch($locked->organization_id, $locked->id)->afterCommit();

            $import->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
