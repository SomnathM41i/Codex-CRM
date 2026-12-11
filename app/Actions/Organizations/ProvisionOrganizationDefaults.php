<?php

namespace App\Actions\Organizations;

use App\Enums\CustomFieldAccess;
use App\Enums\CustomFieldType;
use App\Enums\LeadStage;
use App\Models\CustomFieldDefinition;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Support\Permissions\PermissionCatalogue;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates an organization's default data: the three system roles, the default lead
 * statuses and sources, and the business type's starter custom fields.
 * Idempotent: running it again never duplicates or overwrites customized rows.
 */
final class ProvisionOrganizationDefaults
{
    /** name => stage, is_system, is_default (decision OPEN-9: the confirmed six statuses). */
    private const STATUSES = [
        'New' => [LeadStage::Open, true, true],
        'Contacted' => [LeadStage::Open, false, false],
        'Follow-up' => [LeadStage::Open, false, false],
        'Interested' => [LeadStage::Open, false, false],
        'Converted' => [LeadStage::Won, true, false],
        'Lost' => [LeadStage::Lost, true, false],
    ];

    /** name => is_system */
    private const SOURCES = [
        'CSV Import' => true,
        'Manual Entry' => true,
        'Website' => false,
        'Advertisement' => false,
        'Referral' => false,
    ];

    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Organization $organization): void
    {
        // Roles need the permission catalogue; make sure it is complete (idempotent, cheap).
        if (Permission::query()->where('guard_name', PermissionCatalogue::GUARD)->count() < count(PermissionCatalogue::names())) {
            PermissionCatalogue::sync();
        }

        $this->tenant->runAs($organization, function () use ($organization) {
            DB::transaction(function () use ($organization) {
                $this->createRoles($organization);
                $this->createStatuses();
                $this->createSources();
                $this->createStarterCustomFields($organization);
            });
        });
    }

    private function createRoles(Organization $organization): void
    {
        foreach (PermissionCatalogue::defaultRoles() as $systemKey => $definition) {
            $role = Role::query()->firstOrCreate(
                ['organization_id' => $organization->getKey(), 'system_key' => $systemKey],
                [
                    'name' => $definition['name'],
                    'guard_name' => PermissionCatalogue::GUARD,
                    'is_system' => true,
                    'description' => $definition['description'],
                ],
            );

            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($definition['permissions']);
            }
        }
    }

    private function createStatuses(): void
    {
        $order = 0;

        foreach (self::STATUSES as $name => [$stage, $isSystem, $isDefault]) {
            LeadStatus::query()->firstOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'name' => $name,
                    'stage' => $stage,
                    'is_system' => $isSystem,
                    'is_default' => $isDefault,
                    'sort_order' => $order += 10,
                ],
            );
        }
    }

    private function createSources(): void
    {
        foreach (self::SOURCES as $name => $isSystem) {
            LeadSource::query()->firstOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'is_system' => $isSystem],
            );
        }
    }

    private function createStarterCustomFields(Organization $organization): void
    {
        $template = $organization->businessType()->value('default_custom_fields');
        $fields = is_string($template) ? json_decode($template, true) : $template;

        foreach ((array) $fields as $index => $field) {
            CustomFieldDefinition::query()->firstOrCreate(
                ['entity' => 'lead', 'key' => $field['key']],
                [
                    'label' => $field['label'],
                    'type' => CustomFieldType::from($field['type']),
                    'options' => $field['options'] ?? null,
                    'validation' => $field['validation'] ?? null,
                    'is_required' => false,
                    'is_filterable' => $field['is_filterable'] ?? false,
                    'is_importable' => true,
                    'telecaller_access' => CustomFieldAccess::from($field['telecaller_access'] ?? 'edit'),
                    'sort_order' => ($index + 1) * 10,
                ],
            );
        }
    }
}
