<?php

namespace App\Support\Permissions;

use App\Models\Permission;
use App\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The fixed catalogue of ORGANIZATION-level permissions (PROJECT_ARCHITECTURE.md §7).
 * Organizations combine these into roles; they cannot create new permissions.
 *
 * Scope = permission + sales-team membership: e.g. `leads.view.team` means "leads of the
 * sales teams where I am an active manager". Platform abilities live in PlatformAbility.
 */
final class PermissionCatalogue
{
    public const GUARD = 'web';

    /**
     * name => [group, label]
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const PERMISSIONS = [
        // Organization
        'organization.settings.manage' => ['organization', 'Manage organization settings'],
        'lead_config.manage' => ['organization', 'Manage lead statuses, sources and categories'],
        'custom_fields.manage' => ['organization', 'Manage custom fields'],
        'audit.view' => ['organization', 'View the organization audit log'],

        // Users & roles
        'users.view' => ['users', 'View users'],
        'users.manage' => ['users', 'Create, edit and deactivate users'],
        'roles.manage' => ['users', 'Manage roles and permissions'],

        // Sales teams
        'teams.view' => ['teams', 'View sales teams'],
        'teams.manage' => ['teams', 'Manage sales teams and membership'],

        // Imports
        'imports.create' => ['imports', 'Upload and import lead files'],
        'imports.view' => ['imports', 'View import history and reports'],

        // Lead visibility
        'leads.view.all' => ['leads', 'View all organization leads'],
        'leads.view.team' => ['leads', 'View leads of managed sales teams'],
        'leads.work' => ['leads', 'Receive lead assignments and work assigned leads'],

        // Lead editing
        'leads.create' => ['leads', 'Create leads manually'],
        'leads.update' => ['leads', 'Update lead details'],
        'leads.update_identity' => ['leads', 'Edit lead identity fields (mobile, email, name)'],
        'leads.delete' => ['leads', 'Delete leads'],

        // Assignment
        'assignments.manage.all' => ['assignments', 'Assign, allocate, extend, revoke and reassign any lead'],
        'assignments.manage.team' => ['assignments', 'Assign, distribute, extend, revoke and reassign team leads'],

        // Review queue
        'reviews.manage.all' => ['reviews', 'Handle all expired-lead reviews'],
        'reviews.manage.team' => ['reviews', 'Handle expired-lead reviews of managed teams'],

        // Communication
        'communications.log' => ['communications', 'Log calls, notes and follow-ups on visible leads'],

        // Corrections
        'corrections.request' => ['corrections', 'Request corrections to lead identity fields'],
        'corrections.review' => ['corrections', 'Approve or reject correction requests'],

        // Exports & reports
        'exports.organization' => ['reports', 'Export organization data'],
        'exports.team' => ['reports', 'Export team data'],
        'reports.organization' => ['reports', 'View organization reports'],
        'reports.team' => ['reports', 'View team reports'],
        'reports.own' => ['reports', 'View own performance'],
    ];

    /**
     * Default (system) roles seeded for every organization.
     *
     * @return array<string, array{name: string, description: string, permissions: list<string>}>
     */
    public static function defaultRoles(): array
    {
        return [
            Role::CLIENT_ADMIN => [
                'name' => 'Client Admin',
                'description' => 'Manages the organization\'s CRM: users, teams, imports, assignments and reports.',
                'permissions' => array_values(array_diff(self::names(), [
                    'leads.work',            // admins do not receive telecaller assignments
                    'leads.view.team',       // superseded by leads.view.all
                    'assignments.manage.team',
                    'reviews.manage.team',
                    'exports.team',
                    'reports.team',
                    'reports.own',
                    'corrections.request',
                ])),
            ],
            Role::SALES_MANAGER => [
                'name' => 'Sales Manager',
                'description' => 'Manages telecallers of their sales teams and reviews expired leads.',
                'permissions' => [
                    'users.view', 'teams.view',
                    'leads.view.team', 'leads.update', 'leads.update_identity',
                    'assignments.manage.team', 'reviews.manage.team',
                    'communications.log', 'corrections.review',
                    'exports.team', 'reports.team',
                ],
            ],
            Role::TELECALLER => [
                'name' => 'Telecaller',
                'description' => 'Works the leads currently assigned to them.',
                'permissions' => ['leads.work', 'corrections.request', 'reports.own'],
            ],
        ];
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::PERMISSIONS);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function definitions(): array
    {
        return self::PERMISSIONS;
    }

    /**
     * Create or update every catalogue permission. Idempotent; safe to run on every deploy.
     * Permissions removed from the catalogue are reported, not deleted automatically.
     *
     * @return list<string> names present in the database but no longer in the catalogue
     */
    public static function sync(): array
    {
        foreach (self::PERMISSIONS as $name => [$group, $label]) {
            Permission::query()->updateOrCreate(
                ['name' => $name, 'guard_name' => self::GUARD],
                ['group' => $group, 'label' => $label],
            );
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return Permission::query()
            ->where('guard_name', self::GUARD)
            ->whereNotIn('name', self::names())
            ->pluck('name')
            ->all();
    }
}
