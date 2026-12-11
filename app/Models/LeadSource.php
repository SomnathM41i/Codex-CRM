<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Organization-configurable lead source (Website, Advertisement, CSV Import, Referral…).
 */
class LeadSource extends Model
{
    use BelongsToOrganization, HasFactory;

    public const CSV_IMPORT = 'csv-import';

    public const MANUAL_ENTRY = 'manual-entry';

    protected $fillable = ['name', 'slug', 'is_system', 'is_active'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }
}
