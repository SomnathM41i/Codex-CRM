# Codex CRM – Project Progress

**Last updated:** 2026-12-11
**Current phase:** Phase 4 – Bulk import ✅ complete, **awaiting review before Phase 5**
**Next phase:** Phase 5 – Lead management

---

## Phase status

| Phase | Scope | Status |
|---|---|---|
| 0 | Project inspection, architecture, ER diagram, decisions | ✅ Done — architecture revision 2 approved 2026-12-10 |
| 1 | Environment, scaffold, tenancy core, all migrations/models/enums, permission catalogue, audit + timeline writers, provisioning, seeders, tests | ✅ Done 2026-12-10 |
| 2 | Auth (Fortify, active-account checks, session kill on deactivation), RBAC policies, platform area, role-aware navigation | ✅ Done 2026-12-10 |
| 3 | Organization management (platform), users, custom roles, sales teams & membership history, lead configuration, custom field definitions | ✅ Done 2026-12-10 |
| 4 | Bulk import (reader benchmark first; mapping incl. custom fields, validation, duplicates, preview, chunked jobs, reports) | ✅ Done 2026-12-11 |
| 5 | Lead management (list, filters incl. custom fields, details, status/temperature, timeline, correction requests) | Pending |
| 6 | Assignment engine (assign, allocate to manager, distribute, quantity, round-robin, extend, revoke, concurrency) | Pending |
| 7 | Expiry, review queue (reassign / hold / pool), user-deactivation handling, conversion closing | Pending |
| 8 | Calls, immutable notes, follow-ups, follow-up transfer, reminders | Pending |
| 9 | Role dashboards, reports, logged exports | Pending |
| 10 | Notifications (database + mail, polling), platform support mode | Pending |
| 11 | Hardening: tenant-isolation sweep, permission tests, load test | Pending |
| 12 | Shared-hosting deployment package, cron setup, runbook | Pending |

---

## Phase 4 – what was delivered (2026-12-11)

Design notes, benchmark and measurements: PROJECT_ARCHITECTURE.md §10.4.

### Stack changes (approved)
- **Added `openspout/openspout` 4.28** as the import reader, after the benchmark: Laravel Excel needed 26–28 s for each 1,000-row chunk of a 100k-row XLSX. Laravel Excel stays for the Phase 9 exports.
- **Security patch:** `laravel/framework` 12.76 → **12.77**, fixing advisory GHSA-4829-mfp9-g3rr (operator injection in two-argument `whereRelation` / `wherePivot` / `whereNot`), plus the Symfony 7.4 patch releases. `composer audit` is now clean.

### Screens (sidebar: Imports)
- **Imports list:** file, status, rows, imported, not imported, who and when. Needs `imports.view` or `imports.create`.
- **New import:** upload `.xlsx` or `.csv` (20 MB / 100,000 rows by default; `CRM_IMPORT_MAX_FILE_MB`, `CRM_IMPORT_MAX_ROWS`).
- **Import page:**
  - step 2: map the columns, with sample values and suggestions;
  - live progress while the background jobs run (polling every 2.5 s);
  - step 3: preview with counts and rows per status, then *Import N leads*, *Change the mapping* or *Cancel*;
  - summary of the result, and a problem-rows CSV download.

### Code
- `app/Support/Imports/`: `SpreadsheetReader` (openspout, cells as strings, Excel row numbers), `SharedStringsCacheFactory`, `ImportColumns` (targets and suggestions), `RowNormalizer` (all validation), `ImportFiles`.
- `app/Actions/Imports/`: `UploadImport`, `SaveImportMapping` (with `reopen`), `ConfirmImport`, `CancelImport`.
- `app/Jobs/Imports/`: `ImportJob` (tenant context, lock, time budget, failure handling), `StageImportRows`, `ImportLeadRows`.
- `ImportController`, `UploadImportRequest`, `ImportMappingRequest`, and routes `imports.*`.
- Migration `2026_12_11_100001`: `lead_imports.headers`, `sample_rows`, `csv_delimiter`, `prepared_path`, `prepared_offset`; `lead_import_rows.lead_category_id`.
- `config/crm.php`: an `imports` section.
- New flash type `warning` (shared props and toast).

### Decisions taken in this phase (defaults; tell me to change any)
- **Files:** `.xls` is not accepted (save as `.xlsx` or `.csv`). Only the first sheet is read; the first non-blank row is the header.
- **Required fields:** name and mobile.
- **Duplicate key:** E.164 mobile within the organization; deleted leads count.
- **Duplicates:** within the file, the first valid row wins. A row matching an existing lead is **skipped and linked to it, never overwritten**.
- **Strict matching:** an unknown category or select option makes the row invalid; nothing is silently dropped.
- **New leads:** the default status, the chosen source, and the pool (`available`).
- **Row data:** visible only with `imports.create`; `imports.view` sees counts only.
- **Cancelling:** possible until the import is confirmed. Once confirmed, it runs to the end.
- **Cleanup:** files are deleted when an import ends; problem rows are kept for the report, imported staging rows are deleted.
- **Not yet:** imported leads get no timeline entry yet (Phase 5 shows "imported from …" from `lead_import_id`).

### Tests performed (all on MySQL 8.4)
- `php artisan test`: **182 passed (979 assertions)**. New: `Imports/LeadImportTest` (13 tests), covering:
  - the full CSV flow with every kind of problem row;
  - XLSX with numeric mobiles and date cells;
  - stop-and-resume with 2-row chunks and a 0 s budget;
  - a lead created between the preview and the import;
  - the row limit;
  - cancelling;
  - changing the mapping, which reuses the prepared file;
  - upload rules and mapping rules;
  - the problem report (CSV-injection guard, audit);
  - view-only and telecaller access;
  - cross-organization 404s.
- Larastan level 5: no errors. Pint, Prettier, ESLint, `tsc` and `npm run build` pass.
- **End to end on the dev server, 100k-row XLSX, worker at 128 MB run cron-style:** upload 5.5 s, validation 3.6 min, creation of 100,000 leads 65 s, 0 failed jobs. The benchmark leads were then removed from the demo organization, which is back to its 500 demo leads.
- **Found and fixed during testing:**
  - `row_number` is a reserved word in MySQL 8 and needs quoting in raw SQL;
  - the problem report must re-enter the tenant context, because a streamed body is written after the request has finished (it was empty, not leaking);
  - re-reading from the top made resumes quadratic, fixed with the prepared file.

## Phase 3 – what was delivered (2026-12-10)

Design notes: PROJECT_ARCHITECTURE.md §3.3.

### Screens
| Area | Page | Permission |
|---|---|---|
| Platform | Organizations: create (with first Client Admin), edit, suspend / reactivate with reason | `platform.organizations.manage` |
| Organization | Organization settings (profile, timezone, default country, assignment days, expiry warning, follow-up reminder) | `organization.settings.manage` |
| Organization | Users: list with search/role/status filters, create, edit, change role, deactivate / reactivate, set password | `users.view` / `users.manage` |
| Organization | Roles: list with holder counts, create / edit custom roles from the grouped permission catalogue, delete unused custom roles | `roles.manage` |
| Organization | Sales teams: list, create, edit, team page with managers, telecallers, add/remove member and full membership history | `teams.view` / `teams.manage` |
| Organization | Lead settings: statuses (stage, colour, order, default), sources, categories | `lead_config.manage` |
| Organization | Custom fields: create / edit (types, options, validation, telecaller access, filterable), archive / restore | `custom_fields.manage` |
| Organization | Audit log: filter by action; platform actions shown as "Codex support" | `audit.view` |

### Code
- Actions: `app/Actions/Organizations/*`, `Users/*`, `Roles/*`, `Teams/*`, `LeadConfig/*`, `CustomFields/*`.
- `App\Support\Permissions\PrivilegeGuard` (grant/assign/manage rules, keep-one-admin), `Support\Validation\CommonRules` and `FormOptions`.
- FormRequests in `app/Http/Requests/{Platform,Organization}`; controllers in `app/Http/Controllers/{Platform,Organization}`.
- `Organization::$fillable` no longer includes `code` or `business_type_id`; they are set explicitly by `CreateOrganization` only.
- Frontend: shared `PageHeader`, `FormField`/`FormSection`, `Table`, `Pagination`, `ReasonDialog`, `NativeSelect`, `Textarea`; pages under `resources/js/pages/organization/*` and `platform/organizations/*`.

### Decisions taken in this phase
- One role per user.
- The admin sets the initial password; invitation e-mails come later (Phase 10).
- Client Admins may grant any organization permission; everyone else may grant only what they hold.
- User email is unique across the platform.
- Moving a deactivated telecaller's assignments into the review queue is Phase 7.

### Tests performed (all on MySQL 8.4)
- `php artisan test`: **169 passed (698 assertions)**. New files:
  - Platform/OrganizationManagementTest (7)
  - Organization/UserManagementTest (11)
  - RoleManagementTest (8)
  - TeamManagementTest (8)
  - LeadConfigurationTest (11)
  - OrganizationSettingsAndAuditTest (4)
- Areas covered:
  - privilege escalation;
  - the last-admin rule;
  - cross-tenant IDs (404 or validation errors);
  - membership history and moves;
  - built-in status and source rules;
  - custom-field key, type and option rules;
  - audit-log isolation.
- Larastan level 5: no errors. Pint, Prettier, ESLint and `tsc` pass. `npm run build` OK.
- HTTP smoke test on the running server:
  - all 14 organization pages return 200 for the demo Client Admin;
  - the platform pages return 200 for the platform user;
  - the platform user gets 403 on organization pages.

## Phase 2 – what was delivered (2026-12-10)

### Account rules (login and every request)
- `App\Support\Auth\AccountAccess::denialReason()` — the single rule: user must be active; organization users also need an active (not suspended / terminated / deleted) organization. Platform users have no organization check.
- **Login:** Fortify `authenticateUsing` (also used by the two-factor path). The "deactivated" / "suspended" message is shown only after a correct password, so it cannot be used to probe accounts; wrong passwords get the generic error. Passwords are rehashed when the hashing cost changes.
- **Every request:** `EnsureAccountActive` (web group, runs before route-model binding) signs out a deactivated user or a suspended organization's users immediately, even on sessions already open.
- **Session kill:** `SessionTerminator` deletes stored sessions (database driver) and clears "remember me" tokens. Triggered automatically, after commit, when a user's status becomes inactive or the user is deleted, and for all users of an organization whose status becomes non-active or that is deleted.
- **Last login:** `RecordSuccessfulLogin` listener stores `last_login_at` / `last_login_ip` (also for "remember me" logins; not for accounts about to be rejected).

### Two areas
- **Organization area** (`routes/organization.php`): `auth` + `organization` (`EnsureOrganizationUser`: organization staff whose tenant context is their own organization) + `permission:…` (Spatie middleware, per route). Empty for now; screens arrive from Phase 3.
- **Platform area** (`routes/platform.php`, `/platform`): `auth` + `platform` (`EnsurePlatformUser`) + `can:platform.*` Gates. First screen: **Organizations overview** — aggregate counts only (organizations, active users, leads), via `OrganizationOverviewQuery` (query builder, never tenant models).
- **2FA policy:** `crm.security.platform_requires_two_factor` (`CRM_PLATFORM_REQUIRE_2FA`, default **true**): platform staff without confirmed 2FA are sent to Settings → Security. Set to `false` in the local `.env` only, so the demo platform account works without an authenticator app.
- `/dashboard` (Fortify's home): organization staff see their dashboard; platform staff are redirected to `/platform`.

### Lead visibility and policies
- `App\Queries\VisibleLeadsQuery` — **the only definition of lead visibility**: `leads.view.all` → all organization leads; `leads.view.team` → leads with any assignment (current or past) under a team the user currently manages, leads in those teams' review queues, and leads allocated to the user; `leads.work` → leads whose current assignment is an active, unexpired telecaller assignment to the user (checked against the clock). Fails closed for platform users, inactive users and a tenant context that is not the user's own.
- `App\Enums\LeadVisibilityScope` (organization / team / own / none).
- `App\Policies\LeadPolicy`: `viewAny`, `view`, `create`, `update`, `updateIdentity`, `delete`, `logCommunication`. Writes are denied in a read-only (support-mode) tenant context.

### Frontend
- Shared props: explicit `auth.user` fields (never the whole model), `auth.kind`, `auth.roles`, `auth.permissions`, `auth.platformAbilities`, `organization` (id, name, code, timezone), `flash.success` / `flash.error` (shown as toasts).
- `usePermissions()` hook (UI-only checks) and `useNavigation()` — one navigation list where each entry declares its account kind / permissions / platform ability; sidebar and header show only allowed entries. The sidebar group is labelled with the organization name (or "Platform").
- Organization dashboard shows the user's lead-visibility scope and visible-lead counts by assignment state; platform dashboard shows organization totals and a paginated table.
- Starter-kit GitHub/documentation links and the non-functional search button removed.

### Decisions taken in this phase
- **Email verification stays off:** users are created by administrators and the `User` model does not implement `MustVerifyEmail`, so the `verified` middleware never blocks anyone. Revisit with user invitations in Phase 3.
- **2FA:** available to everyone; **required for platform staff** by default (above).

### Tests performed (all on MySQL 8.4)
- `php artisan test`: **120 passed, 479 assertions**. New in Phase 2:
  - `Auth/AccountStatusTest` (11) — login recorded, deactivated / suspended-organization users refused, generic error on wrong password, 2FA path uses the same rules, platform login, signed out mid-session after deactivation or suspension, sessions + remember tokens removed for exactly the affected users, unrelated profile edits keep sessions.
  - `Auth/AreaAccessTest` (8) — platform redirect, aggregate-only platform screen, organization users blocked from `/platform`, platform 2FA requirement, platform users blocked from organization routes, Spatie permission middleware, guests, shared roles/permissions (no secrets in `auth.user`).
  - `Permissions/LeadVisibilityTest` (12) — admin/manager/telecaller visibility, team history after reassignment to another team, manager who left the team, expiry at the exact second without the scheduler, permission removal, inactive users, cross-tenant contexts, platform users, policy abilities, read-only context.
  - `DashboardTest` (+2) — summary per scope.
- Larastan level 5: no errors. Pint, Prettier, ESLint, `tsc`: passed. `npm run build`: passed.
- HTTP check on the dev server: Client Admin → dashboard (scope organization, 300 leads); Sales Manager → scope team; Telecaller → scope own (demo leads are not assigned yet — assignment is Phase 6); platform account → `/platform` (2 organizations, 500 leads); a temporarily deactivated telecaller is refused at login with the deactivation message.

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
- **Abandoned imports** (uploaded but never confirmed or cancelled) keep their file on the private disk until someone cancels them. An hourly cleanup is planned with the scheduler (§10.2); until then they show in the Imports list.
- **Large XLSX read pass:** the one pass over a 100k-row XLSX takes ~30–40 s in one job (job timeout 300 s). If a host kills CLI processes sooner, lower `CRM_IMPORT_MAX_ROWS` or ask users for CSV, which reads in ~3 s.
- **Laravel 12 / PHP 8.2 support windows:** PHP 8.2 security support ends 31 Dec 2026; Laravel 12 security fixes end ~Feb 2027. A Laravel 13 / PHP 8.4 upgrade must be planned (blocked locally by Smart App Control; could be done via WSL2 or once the PHP build is trusted).
- **Smart App Control** also blocks some native npm binaries; Rollup is replaced by its WASM build. If other tools fail with "An Application Control policy has blocked this file", look for a WASM/JS alternative before anything else.
- MySQL runs as a console process, not a Windows service (no admin rights) — start it with `start-mysql.bat`.
- `esbuild` postinstall script was not approved by npm 11's install-script policy; the build works without it.
- Shared-hosting capabilities still unverified (OPEN-1).
- Demo leads are all in the pool, so managers and telecallers see 0 leads until assignment exists (Phase 6).
- The test suite takes ~3 minutes, mostly because every test organization is provisioned with roles, statuses and sources; acceptable for now, revisit if it grows.
- `php artisan pail` (live log viewer in `composer run dev`) does not run on Windows; start the dev servers without it — `npx concurrently "php artisan serve" "php artisan queue:listen --tries=1 --timeout=0" "npm run dev" --names=server,queue,vite` — and read `storage/logs/laravel.log`.

## Next steps
1. Product owner reviews Phase 4. To try it: log in as admin@demo-matrimony.test / `password`, open **Imports**, and upload an `.xlsx` or `.csv` file with name and mobile columns. A queue worker must be running locally (`php artisan queue:listen`).
2. Phase 5 — lead management: lead list with filters (including custom fields), lead details with the timeline, status and temperature changes, identity-field correction requests (decision L), and "imported from …" on imported leads.
