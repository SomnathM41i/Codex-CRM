<?php

namespace App\Support\Assignments;

use App\Models\Organization;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

/**
 * Assignment durations come from the organization's settings (decision: no hardcoded business
 * values), with the platform defaults in config/crm.php as fallback.
 */
final class AssignmentSettings
{
    private ?Organization $organization = null;

    public function __construct(private readonly TenantContext $tenant) {}

    public function defaultDays(): int
    {
        return max(1, min($this->maxDays(), (int) $this->organization()->setting('default_assignment_days')));
    }

    public function maxDays(): int
    {
        return max(1, (int) $this->organization()->setting('max_assignment_days'));
    }

    /** Validated number of days; null means the organization default. */
    public function days(?int $days, string $field = 'days'): int
    {
        $days ??= $this->defaultDays();
        if ($days < 1 || $days > $this->maxDays()) {
            throw ValidationException::withMessages([$field => __('Choose between 1 and :max days.', ['max' => $this->maxDays()])]);
        }

        return $days;
    }

    private function organization(): Organization
    {
        return $this->organization ??= Organization::query()->findOrFail($this->tenant->id());
    }
}
