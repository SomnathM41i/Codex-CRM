<?php

namespace App\Jobs\Imports;

use App\Enums\CustomFieldType;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Enums\LeadAssignmentState;
use App\Enums\LeadStage;
use App\Models\CustomFieldDefinition;
use App\Models\LeadImport;
use App\Models\LeadImportRow;
use App\Models\LeadStatus;
use App\Notifications\ImportFinished;
use App\Support\Audit\AuditLogger;
use App\Support\Imports\ImportFiles;
use App\Support\Notifications\Notify;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Creates leads from the valid staged rows, chunk by chunk.
 *
 * Leads are inserted with INSERT IGNORE on the (organization_id, mobile_e164) unique key, so a
 * lead created meanwhile by another import or by hand is never duplicated: that row becomes
 * "duplicate_existing" and points to the existing lead. New leads get the default status, the
 * import's source and go to the pool. At the end the uploaded file and the staged rows of
 * imported leads are deleted; problem rows stay for the error report.
 */
class ImportLeadRows extends ImportJob
{
    protected function work(float $deadline): bool
    {
        $import = LeadImport::query()->find($this->importId);
        if ($import === null || $import->status !== ImportStatus::Importing) {
            return false;
        }

        $statusId = LeadStatus::query()->where('is_default', true)->where('is_active', true)->value('id')
            ?? LeadStatus::query()->where('stage', LeadStage::Open->value)->where('is_active', true)->orderBy('sort_order')->value('id');

        if ($statusId === null) {
            $this->markFailed($import, __('There is no active open lead status to give the new leads. Check the lead settings, then upload the file again.'));

            return false;
        }

        /** @var Collection<string, CustomFieldDefinition> $fields */
        $fields = CustomFieldDefinition::query()->where('entity', 'lead')->get()->keyBy('key');
        $chunkSize = (int) config('crm.imports.chunk_size');

        do {
            $rows = LeadImportRow::query()
                ->where('lead_import_id', $import->id)
                ->where('status', ImportRowStatus::Valid->value)
                ->where('row_number', '>', $import->last_processed_row)
                ->orderBy('row_number')->limit($chunkSize)
                ->get();

            if ($rows->isEmpty()) {
                $this->finish($import);

                return false;
            }

            if (! $this->importChunk($import, $rows, (int) $statusId, $fields)) {
                return false;
            }
        } while (microtime(true) < $deadline);

        return true;
    }

    /**
     * @param  Collection<int, LeadImportRow>  $rows
     * @param  Collection<string, CustomFieldDefinition>  $fields
     */
    private function importChunk(LeadImport $import, Collection $rows, int $statusId, Collection $fields): bool
    {
        return DB::transaction(function () use ($import, $rows, $statusId, $fields) {
            $locked = LeadImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ImportStatus::Importing) {
                return false;
            }

            $now = now();
            DB::table('leads')->insertOrIgnore($rows->map(fn (LeadImportRow $row) => [
                'organization_id' => $this->organizationId,
                'lead_import_id' => $locked->id,
                'lead_source_id' => $locked->lead_source_id,
                'lead_category_id' => $row->lead_category_id,
                'lead_status_id' => $statusId,
                'name' => $row->name,
                'mobile_e164' => $row->mobile_e164,
                'mobile_country' => $row->mobile_country,
                'mobile_raw' => $row->mobile_raw,
                'email' => $row->email,
                'location' => $row->location,
                'assignment_state' => LeadAssignmentState::Available->value,
                'created_by' => $locked->uploaded_by,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());

            $first = (int) $rows->first()?->row_number;
            $last = (int) $rows->last()?->row_number;

            // Link every row of the chunk to its lead: created by this import, or already there.
            DB::update(<<<'SQL'
                UPDATE lead_import_rows r
                JOIN leads l ON l.organization_id = r.organization_id AND l.mobile_e164 = r.mobile_e164
                SET r.lead_id = l.id,
                    r.status = IF(l.lead_import_id <=> r.lead_import_id, ?, ?),
                    r.errors = IF(l.lead_import_id <=> r.lead_import_id, NULL, JSON_ARRAY('A lead with this mobile was created while the import was running.')),
                    r.updated_at = ?
                WHERE r.lead_import_id = ? AND r.status = ? AND r.`row_number` BETWEEN ? AND ?
                SQL, [
                ImportRowStatus::Imported->value, ImportRowStatus::DuplicateExisting->value, $now,
                $locked->id, ImportRowStatus::Valid->value, $first, $last,
            ]);

            $this->insertCustomValues($locked, $first, $last, $fields, $now);

            $locked->fill(['last_processed_row' => $last])->save();
            $import->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    /**
     * @param  Collection<string, CustomFieldDefinition>  $fields
     */
    private function insertCustomValues(LeadImport $import, int $first, int $last, Collection $fields, \DateTimeInterface $now): void
    {
        $values = [];

        $imported = LeadImportRow::query()
            ->where('lead_import_id', $import->id)->where('status', ImportRowStatus::Imported->value)
            ->whereBetween('row_number', [$first, $last])->whereNotNull('custom_values')
            ->get(['id', 'lead_id', 'custom_values']);

        foreach ($imported as $row) {
            foreach ($row->custom_values ?? [] as $key => $value) {
                $field = $fields->get($key);
                if ($field === null) {
                    continue;
                }

                $column = $field->type->valueColumn();
                $record = [
                    'organization_id' => $this->organizationId, 'lead_id' => $row->lead_id, 'field_id' => $field->id,
                    'value_string' => null, 'value_text' => null, 'value_number' => null, 'value_date' => null,
                    'value_datetime' => null, 'value_boolean' => null, 'value_json' => null,
                    'created_at' => $now, 'updated_at' => $now,
                ];
                $record[$column] = $field->type === CustomFieldType::MultiSelect ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
                $values[] = $record;
            }
        }

        foreach (array_chunk($values, 1000) as $chunk) {
            DB::table('lead_custom_field_values')->insertOrIgnore($chunk);
        }
    }

    private function finish(LeadImport $import): void
    {
        DB::transaction(function () use ($import) {
            $locked = LeadImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ImportStatus::Importing) {
                return;
            }

            $counts = DB::table('lead_import_rows')->where('lead_import_id', $locked->id)
                ->selectRaw('status, COUNT(*) AS c')->groupBy('status')->pluck('c', 'status')->map(fn ($c) => (int) $c);

            $locked->fill([
                'status' => ImportStatus::Completed,
                'imported_count' => $counts[ImportRowStatus::Imported->value] ?? 0,
                'duplicate_existing_count' => $counts[ImportRowStatus::DuplicateExisting->value] ?? 0,
                'failed_count' => $counts[ImportRowStatus::Failed->value] ?? 0,
                'completed_at' => now(),
            ])->save();

            app(AuditLogger::class)->record('import.completed', $locked, [], [
                'imported' => $locked->imported_count,
                'duplicate_existing' => $locked->duplicate_existing_count,
                'duplicate_in_file' => $locked->duplicate_in_file_count,
                'invalid' => $locked->invalid_count,
            ]);

            $import->setRawAttributes($locked->getAttributes(), true);

            Notify::users((int) $locked->uploaded_by, new ImportFinished((int) $locked->organization_id, (int) $locked->id, (string) $locked->original_filename, false,
                (int) $locked->imported_count, (int) $locked->total_rows - (int) $locked->imported_count));
        });

        // The leads now hold this data; keep only the problem rows (error report).
        do {
            $deleted = LeadImportRow::query()->where('lead_import_id', $import->id)
                ->where('status', ImportRowStatus::Imported->value)->limit(5000)->delete();
        } while ($deleted > 0);

        ImportFiles::delete($import);
    }
}
