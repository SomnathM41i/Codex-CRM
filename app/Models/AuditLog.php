<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Scopes\OrganizationScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * System-wide audit trail. organization_id NULL = platform-level entry.
 * Append-only. Lenient scope: an organization only ever sees its own entries;
 * platform users (no tenant) see all. Written through App\Support\Audit\AuditLogger.
 */
class AuditLog extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected $fillable = [
        'organization_id', 'user_id', 'support_session_id', 'action', 'auditable_type',
        'auditable_id', 'old_values', 'new_values', 'ip_address', 'user_agent',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new OrganizationScope(strict: false));
    }

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return MorphTo<Model, $this> */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}
