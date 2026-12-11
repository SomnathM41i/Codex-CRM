<?php

/*
| Codex CRM platform defaults. Organization-specific values live in organizations.settings
| (read through Organization::setting()) and override these. Never hardcode business
| values elsewhere in the code.
*/

return [

    // Defaults applied to newly created organizations.
    'defaults' => [
        'timezone' => env('CRM_DEFAULT_TIMEZONE', 'Asia/Kolkata'),
        'country' => env('CRM_DEFAULT_COUNTRY', 'IN'),
    ],

    // Fallbacks for organizations.settings keys.
    'organization_defaults' => [
        'default_assignment_days' => 3,
        'max_assignment_days' => 365,
        'expiry_warning_hours' => 24,
        'followup_reminder_minutes' => 30,
    ],

    // Retention policy for terminated organizations (decision R).
    'retention' => [
        'terminated_organization_days' => (int) env('CRM_TERMINATED_RETENTION_DAYS', 90),
        'export_file_days' => 7,
    ],

    // Platform support sessions (decision N).
    'support_sessions' => [
        'max_minutes' => 60,
    ],

    // Lead imports (PROJECT_ARCHITECTURE.md §10.4). Limits are sized for shared hosting.
    'imports' => [
        'disk' => env('CRM_IMPORT_DISK', 'local'), // private disk; files are deleted when the import ends
        'max_file_mb' => (int) env('CRM_IMPORT_MAX_FILE_MB', 20),
        'max_rows' => (int) env('CRM_IMPORT_MAX_ROWS', 100000),
        'chunk_size' => 500, // rows written per database round trip
        'job_seconds' => (int) env('CRM_IMPORT_JOB_SECONDS', 15), // a job stops and re-queues itself after this
        'sample_rows' => 10, // rows shown on the mapping screen
    ],

    // Account security. Platform staff can see every organization's aggregates and open support
    // sessions, so by default they must confirm two-factor authentication before using /platform.
    'security' => [
        'platform_requires_two_factor' => (bool) env('CRM_PLATFORM_REQUIRE_2FA', true),
    ],

    // First platform super admin, created by PlatformAdminSeeder. No default password.
    'platform_admin' => [
        'name' => env('CRM_PLATFORM_ADMIN_NAME', 'Platform Admin'),
        'email' => env('CRM_PLATFORM_ADMIN_EMAIL'),
        'password' => env('CRM_PLATFORM_ADMIN_PASSWORD'),
    ],

];
