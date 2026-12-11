<?php

namespace App\Models;

use App\Enums\ImportRowStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One staged row of an import (preview, error report). Problem rows are kept permanently.
 */
class LeadImportRow extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'lead_import_id', 'row_number', 'raw_data', 'name', 'mobile_raw', 'mobile_e164', 'mobile_country',
        'email', 'location', 'lead_category_id', 'custom_values', 'status', 'errors', 'lead_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => ImportRowStatus::class,
            'raw_data' => 'array',
            'custom_values' => 'array',
            'errors' => 'array',
        ];
    }

    /** @return BelongsTo<LeadImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(LeadImport::class, 'lead_import_id');
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
