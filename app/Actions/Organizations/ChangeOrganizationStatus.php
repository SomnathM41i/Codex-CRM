<?php

namespace App\Actions\Organizations;

use App\Enums\OrganizationStatus;
use App\Models\Organization;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Platform: suspends or reactivates an organization. Suspension signs all its users out
 * (Organization model event → SessionTerminator) and blocks new logins.
 */
final class ChangeOrganizationStatus
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function suspend(Organization $organization, string $reason): void
    {
        $this->change($organization, OrganizationStatus::Active, OrganizationStatus::Suspended, $reason);
    }

    public function reactivate(Organization $organization, string $reason): void
    {
        $this->change($organization, OrganizationStatus::Suspended, OrganizationStatus::Active, $reason);
    }

    private function change(Organization $organization, OrganizationStatus $from, OrganizationStatus $to, string $reason): void
    {
        DB::transaction(function () use ($organization, $from, $to, $reason) {
            $locked = Organization::query()->whereKey($organization->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== $from) {
                throw ValidationException::withMessages([
                    'reason' => __('This organization is :status, so it cannot be changed to :to.', [
                        'status' => $locked->status->label(), 'to' => $to->label(),
                    ]),
                ]);
            }

            $locked->status = $to;
            $locked->suspended_at = $to === OrganizationStatus::Suspended ? now() : null;
            $locked->save();

            $this->audit->record(
                $to === OrganizationStatus::Suspended ? 'organization.suspended' : 'organization.reactivated',
                $locked,
                ['status' => $from->value],
                ['status' => $to->value, 'reason' => $reason],
                organizationId: (int) $locked->getKey(),
            );

            $organization->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
