<?php

namespace App\Actions\Organizations;

use App\Models\Organization;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Updates an organization's profile and assignment defaults. Used by the platform and by the
 * organization's own Client Admin. The code and business type never change.
 */
final class UpdateOrganization
{
    /** Organization-level settings that may be changed (defaults come from config/crm.php). */
    public const SETTINGS = ['default_assignment_days', 'expiry_warning_hours', 'followup_reminder_minutes'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Organization $organization, array $data): Organization
    {
        return DB::transaction(function () use ($organization, $data) {
            $organization->fill(Arr::only($data, ['name', 'email', 'phone', 'address', 'timezone', 'default_country']));

            if (isset($data['settings']) && is_array($data['settings'])) {
                $organization->settings = array_merge(
                    $organization->settings ?? [],
                    array_map('intval', Arr::only($data['settings'], self::SETTINGS)),
                );
            }

            [$old, $new] = AuditLogger::changes($organization);

            if ($new !== []) {
                $organization->save();
                $this->audit->record('organization.updated', $organization, $old, $new, organizationId: (int) $organization->getKey());
            }

            return $organization;
        });
    }
}
