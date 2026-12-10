# Codex CRM – Project Progress

**Last updated:** 2026-12-10
**Current phase:** Phase 1 – Foundation ✅ complete, **awaiting review before Phase 2**
**Next phase:** Phase 2 – Authentication & permissions

---

## Phase status

| Phase | Scope | Status |
|---|---|---|
| 0 | Project inspection, architecture, ER diagram, decisions | ✅ Done — architecture revision 2 approved 2026-12-10 |
| 1 | Environment, scaffold, tenancy core, all migrations/models/enums, permission catalogue, audit + timeline writers, provisioning, seeders, tests | ✅ Done 2026-12-10 |
| 2 | Auth (Fortify, active-account checks, session kill on deactivation), RBAC policies, platform area, role-aware navigation | Pending |
| 3 | Organization management (platform), users, custom roles, sales teams & membership history, lead configuration, custom field definitions | Pending |
| 4 | Bulk import (reader benchmark first; mapping incl. custom fields, validation, duplicates, preview, chunked jobs, reports) | Pending |
| 5 | Lead management (list, filters incl. custom fields, details, status/temperature, timeline, correction requests) | Pending |
| 6 | Assignment engine (assign, allocate to manager, distribute, quantity, round-robin, extend, revoke, concurrency) | Pending |
| 7 | Expiry, review queue (reassign / hold / pool), user-deactivation handling, conversion closing | Pending |
| 8 | Calls, immutable notes, follow-ups, follow-up transfer, reminders | Pending |
| 9 | Role dashboards, reports, logged exports | Pending |
| 10 | Notifications (database + mail, polling), platform support mode | Pending |
| 11 | Hardening: tenant-isolation sweep, permission tests, load test | Pending |
| 12 | Shared-hosting deployment package, cron setup, runbook | Pending |

---

## Phase 1 – what was delivered

### Environment (local development PC)
- **PHP 8.2.12** (existing XAMPP) — product-owner decision; PHP 8.4 is blocked by Windows Smart App Control.
- **MySQL 8.4.9 LTS** in `C:\dev\mysql84`, port **3307**, UTC, utf8mb4, strict mode. Databases `codex_crm` (dev) and `codex_crm_test` (tests). App user `codex_crm`; root and app passwords in `C:\dev\mysql84\credentials.local.txt` (outside the project).
  - Start: `C:\dev\mysql84\start-mysql.bat` · Stop: `C:\dev\mysql84\stop-mysql.bat` (not a Windows service — start it after each reboot).
- XAMPP MariaDB 10.4 is untouched and **not used**.

### Stack actually installed
Laravel 12.76 · Inertia 2 (laravel 2.0.28 / react 2.3) · React 19 · TypeScript 5.9 · Tailwind 4.3 · Vite 7.3 · Fortify 1.45 · Wayfinder 0.1 · spatie/laravel-permission 6.25 (teams mode, key `organization_id`) · maatwebsite/excel 3.1.70 · propaganistas/laravel-phone 6.1 · Larastan 3.16 · PHPUnit 11.5. Starter kit: `laravel/react-starter-kit` commit `8f79a71`. `composer audit`: no advisories.

### Created / changed
- **Starter-kit changes:** public registration removed (Fortify feature, action, page, links, test); self-service account deletion removed (route, controller method, request, component); `/` now redirects to the dashboard; dashboard no longer requires email verification.
- **Config:** `config/crm.php` (platform defaults, retention, support sessions, first platform admin), `config/permission.php` (teams mode), MySQL connection forced to UTC + InnoDB, `.env.example` for MySQL 8.4, tests run on MySQL (`phpunit.xml`), `composer.json` platform pinned to PHP 8.2.12, Rollup → `@rollup/wasm-node` override, pnpm-only `.npmrc` removed, `phpstan.neon` (level 5).
- **Migrations (19):** users extended (organization/platform role, status, soft deletes) + CHECK constraint; business_types; organizations; Spatie permission tables (customized); support_sessions; teams + team_members (history, generated-column uniques); lead_statuses, lead_sources, lead_categories, custom_field_definitions; lead_imports; leads; lead_custom_field_values; lead_import_rows; lead_assignment_batches; lead_assignments (one-open-per-lead unique); lead_reviews (+ deferred FKs); lead_calls, lead_notes, lead_followups, lead_followup_transfers, lead_correction_requests; lead_activities, audit_logs, data_exports; notifications.
- **Enums (24)** in `app/Enums`.
- **Models (26)** in `app/Models`, with relationships, casts, factories annotations, and the `BelongsToOrganization` / `AppendOnly` traits.
- **Tenancy core:** `TenantContext`, `OrganizationScope` (strict / lenient), `BelongsToOrganization`, `ResolveTenant` middleware (priority before route binding), `WithTenantContext` job middleware + `TenantAware` job trait, queue-event context reset, `TenantRule::exists/unique`.
- **Permissions:** `PermissionCatalogue` (30 organization permissions, 3 default roles), `PlatformAbility` (5 platform Gates), `User::getStoredRole()` cross-tenant guard, enforced morph map.
- **Support services:** `AuditLogger` (redacts secrets, tenant-checked), `LeadActivityRecorder` (assignment + team snapshot), `PhoneNormalizer` (E.164, default country, international).
- **Actions:** `ProvisionOrganizationDefaults` (roles, 6 statuses, 5 sources, business-type custom fields; idempotent).
- **Seeders:** permissions, business types (Matrimony / E-commerce / Other with starter fields), platform admin (env only, no default password), `DemoSeeder` (local only).
- **Factories (12)** for tenant-aware test data.

### Tests performed (all on MySQL 8.4)
- `php artisan test`: **87 passed, 304 assertions**. New Phase 1 suites:
  - `Tenancy/OrganizationIsolationTest` (16) — fail-closed scope, cross-tenant find/update, bypass, auto-fill, refusals, read-only mode, lenient user scope, **route binding 404 across tenants**, tenant ignores request input, platform users, queued-job context, tenant validation rules.
  - `Database/SchemaConstraintsTest` (8) — user CHECK, **one open assignment per lead**, history allowed, one active team per telecaller, multi-team managers, per-org mobile uniqueness incl. soft-deleted, FK protection, UTC session.
  - `Database/RelationshipsTest` (5) — full reassignment chain (history stays on the lead, follow-up transfer keeps origin/creator/date), clock-based access, computed overdue, typed custom values, append-only notes/timeline.
  - `Permissions/OrganizationPermissionsTest` (8) — provisioning, idempotency, default role permissions, permission cache across organizations (regression), cross-tenant role block, custom roles, platform Gates.
  - `Support/HistoryWritersTest` (3), `Unit/PhoneNormalizerTest` (10 cases).
- `migrate:fresh --seed` and `migrate:refresh` (all down methods) run cleanly.
- Larastan level 5: no errors. Pint: passed. `tsc`, ESLint, Prettier: passed. `npm run build`: passed.
- HTTP smoke test: `/` → dashboard redirect, guest → login, `/register` 404, demo admin login → dashboard 200.

### Demo accounts (local only, password `password`)
`platform@codex.test` (platform) · `admin@demo-matrimony.test`, `north-manager@demo-matrimony.test`, `north-tc1@demo-matrimony.test` … and the same pattern for `@demo-shop.test`. Re-create with `php artisan migrate:fresh --seed`.

---

## Known issues / risks
- **Laravel 12 / PHP 8.2 support windows:** PHP 8.2 security support ends 31 Dec 2026; Laravel 12 security fixes end ~Feb 2027. A Laravel 13 / PHP 8.4 upgrade must be planned (blocked locally by Smart App Control; could be done via WSL2 or once the PHP build is trusted).
- **Smart App Control** also blocks some native npm binaries; Rollup is replaced by its WASM build. If other tools fail with "An Application Control policy has blocked this file", look for a WASM/JS alternative before anything else.
- MySQL runs as a console process, not a Windows service (no admin rights) — start it with `start-mysql.bat`.
- `esbuild` postinstall script was not approved by npm 11's install-script policy; the build works without it.
- Shared-hosting capabilities still unverified (OPEN-1).
- The starter kit's email-verification feature is still enabled but unused (users are created by admins) — decide in Phase 2.
- The demo dashboard is still the starter-kit placeholder.

## Next steps
1. Product owner reviews Phase 1.
2. Phase 2 — authentication & authorization:
   - block inactive users and inactive/suspended organizations on every request; kill sessions on deactivation; record last login,
   - platform area (`/platform`) behind platform Gates; organization area behind tenant + permission middleware,
   - Policies foundation (`LeadPolicy` visibility rules, `VisibleLeadsQuery`), role-aware navigation and shared permission props,
   - decide email verification, 2FA policy for admins.
