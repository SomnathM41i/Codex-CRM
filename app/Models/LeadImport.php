<?php

namespace App\Models;

use App\Enums\ImportStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One uploaded Excel/CSV file: import history, mapping and progress counters.
 */
class LeadImport extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'uploaded_by', 'lead_source_id', 'original_filename', 'stored_path', 'file_hash', 'file_type',
        'csv_delimiter', 'status', 'headers', 'sample_rows', 'column_mapping', 'total_rows', 'valid_rows', 'imported_count',
        'duplicate_in_file_count', 'duplicate_existing_count', 'invalid_count', 'failed_count',
        'last_processed_row', 'prepared_path', 'prepared_offset', 'batch_id', 'failure_message', 'started_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'headers' => 'array',
            'sample_rows' => 'array',
            'column_mapping' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return BelongsTo<LeadSource, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class, 'lead_source_id');
    }

    /** @return HasMany<LeadImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(LeadImportRow::class);
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }
}
