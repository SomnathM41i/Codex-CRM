<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audited read-only platform access to one organization (decision N).
 * Platform data about an organization, so not tenant-scoped.
 */
class SupportSession extends Model
{
    protected $fillable = ['reason', 'ticket_reference', 'started_at', 'expires_at', 'ended_at', 'ip_address', 'user_agent'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null && $this->expires_at->isFuture();
    }

    /** @return BelongsTo<User, $this> */
    public function platformUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'platform_user_id');
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
