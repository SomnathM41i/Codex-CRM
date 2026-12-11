<?php

namespace App\Actions\Organizations;

use App\Enums\OrganizationStatus;
use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Creates an organization, its defaults (roles, statuses, sources, starter custom fields) and
 * its first Client Admin, in one transaction. Used by the platform (actor = platform user; the
 * admin's email counts as verified) and by public self-registration (no actor; the admin must
 * verify their email before using the CRM).
 */
final class CreateOrganization
{
    public function __construct(
        private readonly ProvisionOrganizationDefaults $provision,
        private readonly TenantContext $tenant,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  organization fields + 'settings'
     * @param  array{name: string, email: string, phone?: string|null, password: string}  $admin
     */
    public function handle(array $data, array $admin, ?User $actor, bool $adminEmailVerified = true): Organization
    {
        return DB::transaction(function () use ($data, $admin, $actor, $adminEmailVerified) {
            $organization = new Organization(Arr::only($data, ['name', 'email', 'phone', 'address', 'timezone', 'default_country']));
            $organization->settings = array_map('intval', Arr::only((array) ($data['settings'] ?? []), UpdateOrganization::SETTINGS));
            $organization->code = strtoupper((string) $data['code']);
            $organization->business_type_id = (int) $data['business_type_id'];
            $organization->status = OrganizationStatus::Active;
            $organization->created_by = $actor?->getKey();
            $organization->save();

            $this->provision->handle($organization);

            $this->audit->record('organization.created', $organization, [], [
                'name' => $organization->name,
                'code' => $organization->code,
                'business_type_id' => $organization->business_type_id,
                'self_registered' => $actor === null,
            ], organizationId: (int) $organization->getKey());

            $this->tenant->runAs($organization, function () use ($organization, $admin, $adminEmailVerified) {
                $user = new User([
                    'name' => $admin['name'],
                    'email' => $admin['email'],
                    'phone' => $admin['phone'] ?? null,
                    'password' => $admin['password'],
                ]);
                $user->organization_id = (int) $organization->getKey();
                $user->status = UserStatus::Active;
                $user->email_verified_at = $adminEmailVerified ? now() : null;
                $user->save();
                $user->assignRole(Role::systemRole($organization, Role::CLIENT_ADMIN));

                $this->audit->record('user.created', $user, [], [
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => 'Client Admin',
                ]);
            });

            return $organization;
        });
    }
}
