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

    // Lead assignment (PROJECT_ARCHITECTURE.md §5.5, §5.10). Runs inside the web request, in
    // short transactions of chunk_size leads, so no queue worker is needed on shared hosting.
    'assignments' => [
        'chunk_size' => 500,
        'max_leads_per_action' => (int) env('CRM_ASSIGN_MAX_LEADS', 5000),
        'max_bulk_revoke' => 500,
        // SKIP LOCKED needs MySQL 8.0+ or MariaDB 10.6+. Turn off on older servers: concurrent
        // actions then wait for each other instead of skipping locked leads.
        'skip_locked' => (bool) env('CRM_ASSIGN_SKIP_LOCKED', true),
    ],

    // Calls, notes and follow-ups (§5.12). Sanity limits on user input, not business rules.
    'communications' => [
        'max_backdate_days' => (int) env('CRM_CALL_MAX_BACKDATE_DAYS', 30), // how far back a call may be logged
        'max_followup_days' => (int) env('CRM_FOLLOWUP_MAX_DAYS', 365),     // how far ahead a follow-up may be scheduled
        'max_call_seconds' => 86400,
        'history_limit' => 50,                                              // calls / notes shown on the lead page
        'reminder_batch' => 1000,                                           // follow-ups handled per organization per run
        'overdue_grace_minutes' => (int) env('CRM_FOLLOWUP_OVERDUE_GRACE', 15), // wait this long past the time before the overdue notice
    ],

    // Dashboards and reports (§5.13). Dates are days in the organization's timezone.
    'reports' => [
        'max_range_days' => (int) env('CRM_REPORT_MAX_RANGE_DAYS', 366),
        'expiring_soon_hours' => 24, // dashboard: "your leads expiring soon"
        'leaderboard_size' => 5,     // dashboard: rows in the team activity list
    ],

    // Logged exports (decision M, §5.13). Built by a queued job into a private file that expires.
    'exports' => [
        'disk' => env('CRM_EXPORT_DISK', 'local'),
        'max_rows' => (int) env('CRM_EXPORT_MAX_ROWS', 50000),
        'expires_hours' => (int) env('CRM_EXPORT_EXPIRES_HOURS', 24),
        'max_open_per_user' => 2,   // exports a user may have waiting or running at once
        'chunk_size' => 1000,
        'stale_minutes' => 120,     // a waiting/running export older than this is marked failed
    ],

    // In-app and e-mail notifications (§11). The bell polls a small JSON endpoint.
    'notifications' => [
        'poll_seconds' => 60,
        'bell_size' => 8,                                                   // newest notifications shown in the bell
        'keep_read_days' => (int) env('CRM_NOTIFICATIONS_KEEP_READ_DAYS', 90),
        'keep_unread_days' => (int) env('CRM_NOTIFICATIONS_KEEP_UNREAD_DAYS', 180),
        'review_batch' => 1000,                                             // new reviews announced per organization per run
    ],

    // Platform support access (decision N, §9): read-only, audited, time-limited.
    'support' => [
        'session_minutes' => (int) env('CRM_SUPPORT_SESSION_MINUTES', 60),
        'lead_timeline_limit' => 50,
    ],

    // Account security. Platform staff can see every organization's aggregates and open support
    // sessions, so by default they must confirm two-factor authentication before using /platform.
    'security' => [
        'platform_requires_two_factor' => (bool) env('CRM_PLATFORM_REQUIRE_2FA', true),

        // Strict-Transport-Security is only sent over HTTPS. Turn it on once the domain is
        // permanently HTTPS (browsers remember it for max_age seconds).
        'hsts' => (bool) env('CRM_HSTS', false),
        'hsts_max_age' => (int) env('CRM_HSTS_MAX_AGE', 31536000),
    ],

    // Public organization sign-up (landing page + /register). The new organization and its Client
    // Admin are active at once; the admin must verify their email before using the CRM.
    'registration' => [
        'enabled' => (bool) env('CRM_SELF_REGISTRATION', true),
    ],

    // Web deployment console (/deploy). Disabled (404) unless CRM_DEPLOY_KEY is set to a random
    // string of at least 32 characters, e.g. the output of: php -r "echo bin2hex(random_bytes(24));"
    'deploy' => [
        'key' => env('CRM_DEPLOY_KEY'),
        'min_key_length' => 32,
        'unlock_minutes' => (int) env('CRM_DEPLOY_UNLOCK_MINUTES', 30),
        'max_attempts' => 5,
        'lockout_minutes' => 15,
    ],

    // Queue on shared hosting: the scheduler starts a short queue drain every minute (needs
    // proc_open). If the host disables proc_open, set CRM_QUEUE_VIA_SCHEDULER=false and add the
    // second cron line shown on the deploy console instead.
    'queue' => [
        'drain_via_scheduler' => (bool) env('CRM_QUEUE_VIA_SCHEDULER', true),
    ],

    // First platform super admin, created by PlatformAdminSeeder. No default password.
    'platform_admin' => [
        'name' => env('CRM_PLATFORM_ADMIN_NAME', 'Platform Admin'),
        'email' => env('CRM_PLATFORM_ADMIN_EMAIL'),
        'password' => env('CRM_PLATFORM_ADMIN_PASSWORD'),
    ],

];
