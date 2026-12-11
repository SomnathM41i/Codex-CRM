<?php

namespace App\Models;

use App\Enums\ExportScope;
use App\Enums\ExportStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A logged data export (decision M). Files live on the private disk and expire.
 */
class DataExport extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'requested_by', 'type', 'scope', 'filters', 'status', 'row_count', 'file_path', 'file_size',
        'completed_at', 'expires_at', 'download_count', 'last_downloaded_at',
    ];

    protected function casts(): array
    {
        return [
            'scope' => ExportScope::class,
            'status' => ExportStatus::class,
            'filters' => 'array',
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
            'last_downloaded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
