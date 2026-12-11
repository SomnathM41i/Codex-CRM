<?php

namespace App\Actions\Imports;

use App\Enums\ImportStatus;
use App\Jobs\Imports\StageImportRows;
use App\Models\LeadImport;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Step 2: saves the column mapping and the lead source, then queues row validation.
 * Also used to change the mapping of a validated import: its staged rows are discarded.
 */
final class SaveImportMapping
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<int, string>  $columns  column index => target
     */
    public function handle(LeadImport $import, array $columns, int $sourceId): void
    {
        DB::transaction(function () use ($import, $columns, $sourceId) {
            $locked = LeadImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [ImportStatus::Mapping, ImportStatus::Ready], true)) {
                throw ValidationException::withMessages(['columns' => __('The mapping can no longer be changed for this import.')]);
            }

            $locked->rows()->delete();

            $locked->fill([
                'column_mapping' => ['columns' => $columns],
                'lead_source_id' => $sourceId,
                'status' => ImportStatus::Validating,
                // The prepared internal file only depends on the upload, so it is reused.
                'total_rows' => $locked->prepared_path === null ? 0 : $locked->total_rows,
                'valid_rows' => 0, 'invalid_count' => 0, 'duplicate_in_file_count' => 0, 'duplicate_existing_count' => 0,
                'last_processed_row' => 0, 'prepared_offset' => 0, 'failure_message' => null,
            ])->save();

            $this->audit->record('import.mapping_saved', $locked, [], ['columns' => array_values($columns), 'lead_source_id' => $sourceId]);

            StageImportRows::dispatch($locked->organization_id, $locked->id)->afterCommit();

            $import->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Back from the preview to the mapping screen; the staged rows are discarded.
     */
    public function reopen(LeadImport $import): void
    {
        DB::transaction(function () use ($import) {
            $locked = LeadImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ImportStatus::Ready) {
                throw ValidationException::withMessages(['import' => __('The mapping can no longer be changed for this import.')]);
            }

            $locked->rows()->delete();
            $locked->fill(['status' => ImportStatus::Mapping])->save();
            $this->audit->record('import.mapping_reopened', $locked);

            $import->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
