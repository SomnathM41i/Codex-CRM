# Codex CRM – Project Progress

**Last updated:** 2026-12-11
**Current phase:** Phase 12 – Deployment console, GitHub deploy branch, runbook ✅ complete, **awaiting review**
**Next phase:** first live deployment on the shared host (follow DEPLOYMENT.md)

---

## Phase status

| Phase | Scope | Status |
|---|---|---|
| 0 | Project inspection, architecture, ER diagram, decisions | ✅ Done — architecture revision 2 approved 2026-12-10 |
| 1 | Environment, scaffold, tenancy core, all migrations/models/enums, permission catalogue, audit + timeline writers, provisioning, seeders, tests | ✅ Done 2026-12-10 |
| 2 | Auth (Fortify, active-account checks, session kill on deactivation), RBAC policies, platform area, role-aware navigation | ✅ Done 2026-12-10 |
| 3 | Organization management (platform), users, custom roles, sales teams & membership history, lead configuration, custom field definitions | ✅ Done 2026-12-10 |
| 4 | Bulk import (reader benchmark first; mapping incl. custom fields, validation, duplicates, preview, chunked jobs, reports) | ✅ Done 2026-12-11 |
| 5 | Lead management (list, filters incl. custom fields, details, status/temperature, timeline, correction requests) | ✅ Done 2026-12-11 |
| 6 | Assignment engine (assign, allocate to manager, distribute, quantity, round-robin, extend, revoke, concurrency) | ✅ Done 2026-12-11 |
| 7 | Expiry, review queue (reassign / hold / pool), user-deactivation handling, conversion closing | ✅ Done 2026-12-11 (conversion closing done early in Phase 5) |
| 8 | Calls, immutable notes, follow-ups, follow-up transfer, reminders | ✅ Done 2026-12-11 |
| 9 | Role dashboards, reports, logged exports | ✅ Done 2026-12-11 |
| 10 | Notifications (database + mail, polling), platform support mode | ✅ Done 2026-12-11 |
| 11 | Hardening: tenant-isolation sweep, permission tests, load test | ✅ Done 2026-12-11 |
| 11b | Public landing page, organization self-registration (no platform approval, email verification), Client Admin "Log in as" staff | ✅ Done 2026-12-11 |
| 12 | Shared-hosting deployment: key-protected `/deploy` console, `crm:release` (zip or built `production` branch on GitHub), production `.env` template, scheduler-driven queue, runbook | ✅ Done 2026-12-11 |

---

## Phase 12 – what was delivered (2026-12-11)

Requested: "a deployment UI from where I can run migrations, seeders and everything needed for deployment, reachable with a key set in .env", plus "build the project locally and push it to GitHub, because we deploy on shared hosting". The product owner chose a **separate `production` branch** for the built app.

### Deployment console – `/deploy`
- **Gate:**
  - Exists only while `CRM_DEPLOY_KEY` has at least 32 characters; otherwise it returns 404.
  - The key is typed into a form and never put in a URL. It is compared in constant time.
  - After 5 wrong keys, the IP is locked out for 15 minutes. The lockout uses the file cache, so it works before the database exists.
  - A correct key sets an encrypted, HttpOnly, SameSite=Strict cookie, limited to `/deploy` and valid for 30 minutes. The cookie holds a fingerprint of the key, so changing the key ends every unlock, and a random form token that every action must send back.
  - Pages are `noindex` and `no-store`.
- **Independent of the rest of the app:** no session, database or Inertia is needed. It is a standalone Blade page with inline styles. It still works on a fresh server with no tables, without `public/build`, and in maintenance mode.
- **Actions (fixed list; nothing deletes data, no fresh/reset/rollback/wipe):**
  - Run full deployment: maintenance on → `migrate --force` → `db:seed --force` (reference data only; demo data only when `APP_ENV=local`) → `optimize:clear` → `optimize` → `queue:restart` → maintenance off. It stops at the first failure and leaves maintenance on.
  - Database: migration status, run migrations, seed reference data.
  - Caches: rebuild caches, clear caches.
  - Files: create storage link.
  - Queue: process queued jobs now, restart workers, retry failed jobs, run the scheduler once.
  - Maintenance: on, off.
  - Every action runs in-process (`Artisan::call`), so no shell access is needed. Only one action runs at a time (file lock). The output of each step is shown once after the run.
- **Health checks:**
  - Server: PHP version and extensions, `proc_open`, upload limits, writable folders, frontend build, storage link.
  - Configuration: APP_KEY, environment, debug off, https APP_URL, secure cookies, mail not `log`, config cache, maintenance state.
  - Database: connection, pending migrations, platform admin present (with a reminder to remove `CRM_PLATFORM_ADMIN_PASSWORD`).
  - Queue: scheduler heartbeat age, waiting jobs, failed jobs.
- **Cron line** to paste, built from the server's real path.
- **Logging:** every unlock, failed key and action goes to `storage/logs/deploy.log` and to the platform audit log (`deploy.unlocked`, `deploy.unlock_failed`, `deploy.ran`).

### Scheduler and queue on shared hosting
- One cron line (`schedule:run` every minute). The scheduler writes a heartbeat. With `CRM_QUEUE_VIA_SCHEDULER=true` (the default), it also drains the queue each minute: `queue:work --stop-when-empty --max-time=50`, without overlapping.

### Release builder – `php artisan crm:release`
- Copies only what the server needs, runs `composer install --no-dev --classmap-authoritative`, and checks that the packaged app boots without dev packages.
- Ships `public/build`, `.env.example` (the production template), a root `.htaccess` fallback and `.gitignore`. It never ships `.env`, tests, `node_modules`, frontend sources, logs or uploads.
- `--push` commits the build to the **`production`** branch of the same GitHub remote, one commit per release, with history kept, and pushes it. The host pulls that branch (cPanel → Git Version Control). Without `--push` it writes a zip instead (about 13 MB, 10.4k files).

### Files
- **New:**
  - `app/Http/Controllers/DeployController.php`
  - `app/Support/Deploy/{DeployAccess,DeployActions,DeployChecks}.php`
  - `routes/deploy.php`
  - `resources/views/deploy/{layout,unlock,console}.blade.php`
  - `app/Console/Commands/BuildRelease.php`
  - `.env.production.example`
  - `DEPLOYMENT.md`
  - `tests/Feature/Deploy/DeployConsoleTest.php` (11 tests)
- **Changed:**
  - `bootstrap/app.php`: deploy routes outside the web group; excepted from maintenance mode.
  - `config/crm.php`: `deploy.*`, `queue.drain_via_scheduler`.
  - `routes/console.php`: heartbeat and queue drain.
  - `.env.example`
  - `RouteIsolationSweepTest`: the deploy routes are public by design, gated by the key.

### Decisions taken in this phase (defaults; tell me to change any)
- `storage:link` is not part of the full deployment, because a host that blocks symlinks must not leave the site in maintenance mode. It is a separate button and health check.
- Seeding from the console runs `DatabaseSeeder`, which never creates demo data outside `APP_ENV=local`.
- Emptying `CRM_DEPLOY_KEY` (then rebuilding caches) switches the console off between deployments.

---

## Phase 11b – what was delivered (2026-12-11)

Requested by the product owner, with answers to four questions: a generic Codex CRM landing page; a form asking for organization basics and the admin account; access straight away plus email verification; staff access through a **"Log in as"** button. Showing staff passwords was not chosen: passwords are stored one-way, so they cannot be shown.

### Screens
- **`/` – landing page** for visitors: what the CRM does for matrimony and e-commerce telecalling teams, features, the three steps, plus **Log in** and **Register your organization**. Signed-in users go straight to their dashboard.
- **`/register` – Register your organization:**
  - Organization: name, business type (decides the starter custom fields), office phone (optional), city/address (optional), country, timezone.
  - Your admin account: full name, mobile number, email, password and confirmation.
  - The organization is **active immediately, with no platform approval**. Default roles, statuses and sources are created, and the person becomes its **Client Admin**, signed in at once. The organization code is generated from the name (e.g. `SHUBHVIVAHPU`; a suffix is added if taken). Assignment settings start at the platform defaults and can be changed under Organization settings.
  - **Email verification:** a confirmation link is emailed and the CRM opens only after it is clicked ("Resend" is available). Locally the email is written to `storage/logs/laravel.log`.
  - Protection: 5 attempts per 10 minutes per IP, a hidden honeypot field for bots, a unique email, and strong-password rules. It can be switched off with `CRM_SELF_REGISTRATION=false`.
- **Login page:** "New to Codex CRM? Register your organization" link.
- **Users → "Log in as"** button (Client Admins only) on each active Sales Manager, Telecaller or custom-role user. After a confirmation, the admin sees the CRM exactly as that person does, with that person's own permissions. An amber banner on every page reads "You are logged in as … (by …)", with **Return to my account**.

### "Log in as" rules
- Allowed only for a **Client Admin**, and only on an **active** user of **their own organization** who is **not a Client Admin** and not themselves. Other organizations' users return 404. Custom roles holding `users.manage` cannot use it.
- Every request re-checks the admin behind the session. If the admin is deactivated, demoted or suspended meanwhile, the whole session ends.
- While logged in as someone, their password, 2FA, profile and notification settings cannot be changed (403).
- Audit log: `user.impersonation_started` / `user.impersonation_ended`, written by the admin. **Every audit entry written meanwhile carries `impersonated_by`** (the admin's id). Logging in as someone does not update their "last login".
- Lead timelines (calls, notes, status changes) record the impersonated person as the author. The audit log shows who really acted.

### Email verification for everyone (side effect, by design)
`User` now implements `MustVerifyEmail`, and the organization area plus the dashboard require a verified email. Accounts created by an admin or by the platform are **verified on creation** (the creator vouches for the address). A migration marked **all existing users verified**. A user who changes their own email in Profile must confirm the new address before using the CRM again.

### Decisions taken (defaults; tell me to change any)
- A Client Admin cannot log in as another Client Admin.
- Registration is open to any business type marked active by the platform.
- The platform still sees and can suspend self-registered organizations (Organizations list); there is just no approval step.
- No CAPTCHA (would need a third-party service and your approval); the honeypot and rate limit are used instead.

### Tests
- New: `Auth/OrganizationRegistrationTest` (8): landing and registration are public; signed-in users skip them; self-registration creates an active organization, Client Admin, audit entry and verification email; the CRM stays closed until verification; codes are unique and emails cannot be reused; honeypot and validation; the switch-off; admin-created staff need no verification.
- New: `Organization/ImpersonationTest` (6): log in as and return, with banner, audit, no last-login change and the target's own permissions; blocked account-security changes; refusals (other admin, inactive, self, other organization 404, managers/telecallers 403, custom role with `users.manage`); session ends when the admin loses access; stop without a session is harmless.
- Full suite: **281 passed (2,963 assertions)**; Larastan level 5: no errors; Pint, ESLint, Prettier, `tsc`: clean; `npm run build`: OK. Dev server: `/`, `/register`, `/login` answer 200.
- Updated: `Auth/PublicAccessTest` (landing page instead of a redirect; Fortify's single-user sign-up stays off). Route sweep: `register` added to the public list; `users/{user}/impersonate` is covered by the cross-tenant sweep automatically.

### Files
- **New:** `routes/web.php` (rewritten), `app/Http/Controllers/Auth/{OrganizationRegistrationController,ImpersonationController}.php`, `app/Http/Requests/Auth/RegisterOrganizationRequest.php`, `app/Support/Auth/Impersonation.php`, `app/Http/Middleware/GuardImpersonation.php`, migration `2026_12_11_120001_mark_existing_users_verified`, `resources/js/pages/welcome.tsx`, `resources/js/pages/auth/register-organization.tsx`, `resources/js/components/impersonation-banner.tsx`, the two test files.
- **Changed:** `CreateOrganization` (optional actor, admin-verified flag, `self_registered` in the audit entry), `CreateUser` (verified on creation), `User` (`MustVerifyEmail`), `RecordSuccessfulLogin`, `AuditLogger` (`impersonated_by`), `HandleInertiaRequests` (`impersonation` prop), `UserController` (`can_impersonate`), `FortifyServiceProvider` (`canRegister`), `routes/organization.php` (`verified`, impersonate route), `bootstrap/app.php`, `config/crm.php` (`registration.enabled`), the login page, the users list, both app layouts, `types/global.d.ts`.

---

## Phase 11 – what was delivered (2026-12-11)

No new screens. This phase checked that what exists is safe and fast at scale, and fixed what it found.

### Tenant-isolation sweep (`tests/Feature/Tenancy/RouteIsolationSweepTest.php`)
The tests read the **live route table**, so a route added later is covered automatically. A route with a record parameter the sweep doesn't know makes the test fail and name it.
- **Every organization route that takes a record id** (leads, follow-ups, corrections, custom fields, imports, exports, categories, sources, statuses, roles, teams, members, users, notifications): an admin of organization B sends every HTTP method with organization A's real ids. Every request must answer 403 or 404, never a page, a redirect or a validation error. A fingerprint of **every row organization A owns, in every table with `organization_id`**, must be unchanged afterwards. 41+ method/route pairs are checked.
- **Control:** the same GET routes open normally (not 403/404) for organization A's own admin, which proves the ids are real.
- **Middleware is declared on every route:** every route outside the short public list (login, password reset, 2FA challenge, health) requires sign-in. Organization controllers carry `organization`; platform routes carry `platform` plus a `can:platform.*` ability.
- **Organization staff cannot reach any platform route** (every method answers 403/404, and nothing is suspended).
- **An `organization_id` in the request body is ignored:** a lead or team posted with another organization's id is created in the user's own organization, or not at all.
- Result: **no leak found.**

### Permission matrix (`tests/Feature/Permissions/PermissionMatrixTest.php`)
- **Pinned:** the expected pages for Client Admin, Sales Manager and Telecaller are written out (20, 18 and 19 pages: 200 or 403). A change to the permission catalogue or the seeding that quietly widens a role fails here.
- **Derived:** every organization route's own `permission:` / `can:` middleware is honoured for all three roles. Denied writes answer 403 before any validation. In-controller narrowing is listed explicitly (the telecaller performance CSV, refused by Decision M).

### Security headers (new `SecurityHeaders` middleware, web group)
`X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (camera, microphone, geolocation, payment, USB off), `Cross-Origin-Opener-Policy: same-origin`, and a CSP of `frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'`. HSTS is sent only over HTTPS and only when `CRM_HSTS=true`, set once the domain is permanently HTTPS. Script and style sources are not restricted yet (see Known issues).

### Dependency audit
`composer audit`: no advisories. `npm audit --omit=dev`: 0 vulnerabilities.

### Load test (separate database `codex_crm_load`; dev and test data untouched)
Dataset, all in **one organization**: **200,300 leads, 120,000 assignments (60,000 open), 400,000 calls, 120,000 follow-ups, 100,000 notes, 500,000 timeline entries, 13,318 open reviews**, 46 telecallers in 2 teams. The busiest telecaller holds 1,071 active leads. Pages were measured in-process through the full HTTP stack (middleware, policies, Inertia), median of 3 runs after one warm-up, on the local Windows PC (MySQL 8.4, 256 MB buffer pool).

| Page | Before | After |
|---|---|---|
| Telecaller dashboard / leads / follow-ups | 1.1 s / 0.70 s / 0.14 s | **0.26 s / 0.12 s / 0.22 s** |
| Manager leads | 2.1 s | **1.0–1.2 s** |
| Manager follow-ups (whole team) | **8.7 s** | **2.1 s** |
| Manager dashboard / reports | 4.8 s / 1.3 s | 3.5 s / 2.1 s (see Known issues) |
| Admin dashboard | 2.4 s | **1.5 s** |
| Admin leads (any filter, any page) | 0.37–0.62 s | 0.62–0.81 s (unchanged within noise) |
| Admin follow-ups today (everyone) | 1.9 s | **1.4 s** |
| Admin reports (period / 90 days) | 1.35 s / 1.7 s | **0.78 s / 0.77 s** |
| Lead page (busiest lead), any role | 0.09–0.28 s | 0.15–0.50 s |
| Users, teams, audit log, exports, bell | 34–78 ms | 34–78 ms |

Every page answered 200; no page ran away in query count (12–152 queries; the counts are permission/role loads, not per-row N+1).

**Fixes made:**
- **Lead visibility** (`VisibleLeadsQuery`). Each rule is now an uncorrelated `leads.id IN (…)` / `current_assignment_id IN (…)` on an indexed table, instead of a correlated `EXISTS` re-run for every lead. A single rule (telecallers) is no longer wrapped in `OR 1 = 0`, so MySQL can semi-join it. Each subquery still filters its own table by `organization_id`. Semantics are unchanged; all visibility, assignment, follow-up, review and report tests pass.
- **Reports:** `lead_assignments` is joined only for team-scoped reports, not for every report. Index hints keep three aggregates on the index that reads only the chosen period (MySQL otherwise preferred an index that scans all history to avoid a temporary table).
- **Follow-ups page:** reuses the tab count for pagination instead of counting the same list twice.
- **Migration `2026_12_11_110001_add_load_test_indexes`:** covering indexes for the lead count, state grouping and assignable-pool count; for the team visibility rule (`lead_assignments`, `lead_reviews`); for assigned/calls/follow-ups per user over a period. One calls index and one follow-ups index are replaced by wider ones with the same prefix. The migration runs up, down and up again cleanly.

### Decisions taken in this phase (defaults; tell me to change any)
- The CSP restricts only what cannot break the app. A strict script policy (nonces through Vite) needs a browser check of every page and is proposed for Phase 12.
- HSTS is off until you confirm the production domain is HTTPS-only (`CRM_HSTS=true`).
- Load data stays in `codex_crm_load` (local only, can be dropped any time). The generator and benchmark scripts were scratch tools and are not part of the project.

### Problems found and fixed during the phase
- A migration that drops an index a foreign key relies on must create the replacement first (MySQL refuses otherwise). Fixed in the new migration.
- **Local dev database only:** while fixing that, a rollback undid the Phase 10 notification-columns migration and reapplied it. Notification preferences and the `notified_at` marks were reset; the next `crm:send-review-alerts` may notify reviewers once more.

### Tests performed (all on MySQL 8.4)
- New: `Tenancy/RouteIsolationSweepTest` (5), `Permissions/PermissionMatrixTest` (2), `Security/SecurityHeadersTest` (2).
- `php artisan test`: **267 passed (2,805 assertions)**, up from 258. Larastan level 5: no errors. Pint: passed. No frontend files changed.
- The new migration ran on the dev database and was rolled back and re-applied cleanly; dev server smoke test: login page 200 with the new headers.

### Files
- **New:** `app/Http/Middleware/SecurityHeaders.php`, `database/migrations/2026_12_11_110001_add_load_test_indexes.php`, the three test files above.
- **Changed:** `app/Queries/VisibleLeadsQuery.php`, `app/Queries/Reports/PerformanceReport.php`, `app/Http/Controllers/Organization/FollowupController.php`, `bootstrap/app.php`, `config/crm.php` (`security.hsts`, `security.hsts_max_age`).

---

## Phase 10 – what was delivered (2026-12-11)

Design notes: PROJECT_ARCHITECTURE.md §9, §11.1 and §10.2. One migration: `2026_12_11_100003_add_notification_columns` (`users.notification_preferences`, `lead_reviews.notified_at`).

### Screens
- **Bell** in the header of every page: unread count (refreshed every 60 s while the tab is visible, through a small JSON endpoint), the newest 8 notifications, *Mark all as read*, *All notifications*. Clicking one marks it read and opens what it is about.
- **Notifications page** (`/notifications`): all or unread, paginated.
- **Settings → Notifications:** which types are also e-mailed. In-app notifications are always on.
- **Platform → Support access:** open read-only access to an organization (reason required, optional ticket), list of sessions (own; all for staff with `platform.audit.view`) with pages viewed, *Continue* and *End*. The platform dashboard has a *Support access* link on each organization.
- **Support views** (inside a session; amber banner with expiry and *End access*): Overview (profile, settings, numbers, teams, lead configuration), Users (roles, teams, status, 2FA, last sign-in), Imports & audit log (actions only), Look up a lead (one lead by ID or exact mobile, contact details masked, history as events only).

### Notifications sent
| Type | To | E-mail by default |
|---|---|---|
| Leads assigned / allocated (one per person per action, including review reassignments) | the recipient | yes |
| Leads expiring soon (existing) | the telecaller | yes |
| Follow-up due soon (existing) | the follow-up's owner | no |
| Follow-ups overdue (existing) | owner / reviewers | yes |
| Leads waiting for review (new, every 5 min) | team managers, else Client Admin reviewers | yes |
| Correction approved / rejected | the requester | no |
| Import finished / stopped | the uploader | yes |
| Export ready / failed | the requester | yes |
| Codex support opened access | the organization's audit viewers (Client Admin) | always |

### Background work (cron)
- `crm:send-review-alerts`, every 5 minutes: each review is announced once (`notified_at`), grouped per reviewer.
- `crm:prune-notifications`, daily 02:30: read notifications after 90 days, all after 180 days.
- E-mails go through the queue (database queue drained by cron on shared hosting); the in-app entry is written at once.

### Decisions taken in this phase (defaults; tell me to change any)
- **Support access is a separate, narrow area**, not the client's own screens. It shows set-up, users, imports and the audit log, and **one lead at a time** by exact ID or mobile, with mobile and e-mail masked (`+91••••••1111`, `a•••@example.com`) and history as event names only. No lead lists, call notes, note text, exports or changes.
- **Read-only is enforced three times:** only GET routes exist and the middleware rejects anything else; every tenant model refuses writes in the read-only context; a Gate rule denies every non-view ability.
- **Sessions last 60 minutes** (`CRM_SUPPORT_SESSION_MINUTES`). Only the platform user who opened a session can use or end it; opening another ends the previous one.
- **Transparency:** `support.started`, every `support.viewed` (page + query) and `support.ended` are written to the organization's own audit log, linked to the session, where its admin sees them as "Codex support" (OPEN-14). Audit viewers are notified at once, always by e-mail.
- **E-mail defaults** as in the table. Due-soon and correction results are in-app only by default, because they can be frequent.
- **Notification text is built from stored data only** (counts, file names, times): no customer names or numbers in e-mails.

### Bug found and fixed
- In-process ("sync") queue jobs cleared the caller's tenant context when they finished. Storing a notification in the middle of a request or job could therefore leave the rest of that request with no organization. Tenant queries then failed closed (no leak), but work was silently skipped: the import clean-up deleted nothing. The reset now applies only to real worker jobs. A regression test was added.

### Tests performed (all on MySQL 8.4)
- `tests/Feature/Notifications/NotificationsTest.php` (8 tests): one grouped notification per assignment, in-app and e-mail; e-mail choices (unknown types ignored, support access cannot be turned off); the bell shows only your own notifications (someone else's id is 404 and stays unread); opening marks read; mark all read; review alerts sent once to the team manager; export-ready notice; tenant context kept after sending; pruning.
- `tests/Feature/Support/SupportModeTest.php` (6 tests): start is audited and the organization's admin is e-mailed; organization staff cannot open support access; all four views work, contact details are masked, every view is audited in the organization's log and shown to its admin as "Codex support"; POST is refused, client screens are not reachable, the Gate denies updates and models refuse writes; only the opener, only while open, ended and expired sessions redirect; a new session ends the previous one.
- **Full suite: 258 passed (2,282 assertions).** Larastan level 5: no errors. Pint, ESLint, Prettier, TypeScript: clean. `npm run build`: OK.
- **Local smoke test:** notifications page, notification settings and dashboard as the demo admin and a telecaller → 200; `crm:send-review-alerts` and `crm:prune-notifications` ran without errors. Platform support screens were tested by the feature tests only (the local platform account needs 2FA to sign in).

### Files
- **New:** migration `2026_12_11_100003_add_notification_columns.php`; `app/Notifications/{CrmNotification,LeadsAssigned,ReviewsWaiting,CorrectionReviewed,ImportFinished,ExportFinished,SupportAccessStarted}.php`; `app/Support/Notifications/{NotificationTypes,NotificationPreferences,NotificationPresenter,Notify}.php`; `app/Actions/Reviews/SendReviewAlerts.php`; `app/Actions/Support/{StartSupportSession,EndSupportSession}.php`; `app/Console/Commands/{SendReviewAlerts,PruneNotifications}.php`; `app/Http/Middleware/EnterSupportSession.php`; `app/Http/Controllers/NotificationController.php`; `app/Http/Controllers/Settings/NotificationSettingsController.php`; `app/Http/Controllers/Platform/{SupportSessionController,SupportViewController}.php`; `resources/js/types/notifications.ts`; `resources/js/components/notification-bell.tsx`; `resources/js/pages/notifications/index.tsx`; `resources/js/pages/settings/notifications.tsx`; `resources/js/pages/platform/support/{index,show}.tsx`; `tests/Feature/Notifications/NotificationsTest.php`; `tests/Feature/Support/SupportModeTest.php`.
- **Changed:** `config/crm.php` (`notifications`, `support`); `app/Notifications/{AssignmentsExpiringSoon,FollowupsDue}.php` (now on the common base, e-mail capable); `app/Models/{User,LeadReview}.php` (casts); `app/Actions/Assignments/{AssignLeads,ReassignLead}.php`, `app/Http/Controllers/Organization/ReviewController.php`, `app/Actions/Corrections/ReviewCorrection.php`, `app/Jobs/Imports/{ImportLeadRows,ImportJob}.php`, `app/Jobs/Exports/GenerateLeadExport.php` (notifications); `app/Support/Followups/FollowupRecipients.php` (`reviewersOf()` public); `app/Providers/AppServiceProvider.php` (read-only Gate rule; sync-job tenant fix); `app/Http/Middleware/HandleInertiaRequests.php` (`notifications` prop); `bootstrap/app.php` (`support` alias); `routes/{settings,platform,console}.php`; `resources/js/{components/app-sidebar-header.tsx,layouts/settings/layout.tsx,hooks/use-navigation.ts,pages/platform/dashboard.tsx,types/global.d.ts,types/index.ts}`; generated Wayfinder files.

---

## Phase 9 – what was delivered (2026-12-11)

Design notes: PROJECT_ARCHITECTURE.md §5.13 and §10.2. No schema change: `data_exports` was created in Phase 1.

### Screens
- **Dashboard** (rebuilt; each block appears only with the matching permission):
  - *Your work* (`leads.work`): leads assigned to you and how many expire within 24 hours, overdue follow-ups and those still due today, your calls today (connected, talk time), conversions this month.
  - *Organization* / *Your teams* (`reports.organization` / `reports.team`): calls today, follow-ups overdue now, conversions and win rate this month, new leads this month, and the 5 most active people this month.
  - Waiting queues: leads waiting for review (reviewers), correction requests (`corrections.review`).
  - The existing "leads by assignment state" summary stays.
- **Reports** (sidebar; `reports.organization|team|own`):
  - date range in the organization's timezone (default: this month so far; at most 366 days; bad dates fall back to the default);
  - team filter (any team for organization level, only managed teams for team level);
  - totals; *Work per person*: leads assigned, calls, connected (%), talk time, follow-ups done, overdue now, converted, lost, win rate;
  - pipeline of leads created in the period: by stage, current status, source and temperature (organization and team level only);
  - **Download CSV** of the per-person table (needs an export permission; logged).
- **Exports** (sidebar; `exports.organization|team`): your exports with status (waiting / preparing / ready / failed / expired), rows, size, expiry and a download button; the page refreshes itself while one is being prepared. Organization-level exporters can switch to *Everyone's exports* (a log; only the requester can download).
- **Leads list:** new **Export** button (Excel or CSV) that exports the list with the current search and filters.

### Background work (cron)
- Lead exports are built by a queued job (`GenerateLeadExport`), so they need the queue drain cron line (§10.2). Locally the running `queue:listen` handles them.
- `crm:prune-exports`, **hourly**: deletes files past their expiry (marks the export *expired*) and fails exports still waiting after 2 hours (no worker ran).

### Decisions taken in this phase (defaults; tell me to change any)
- **Report levels:** `reports.organization` → everyone; `reports.team` → only work done *for the teams the manager currently manages*. That is counted by the team recorded on the assignment the work happened under, so a telecaller's earlier work for another team is not shown (same rule as the lead history). `reports.own` → the telecaller's own numbers, no pipeline.
- **Conversions** are credited to the telecaller whose assignment was current when the lead was closed; if none (pool lead, manager allocation) to the person who closed it. A lead counts once per person even if reopened and converted again.
- **Connected calls** = outcomes *answered*, *interested*, *not interested*.
- **"Overdue now"** is always the current count, not limited to the chosen period.
- **Export scope** comes from permissions only: `exports.organization` → any lead the user can see; `exports.team` → only leads of their teams (plus leads allocated to them). Telecallers have neither, so they cannot export (decision M). No export in support mode.
- **Limits:** at most 50,000 rows per export (`CRM_EXPORT_MAX_ROWS`); over the limit the user is asked to narrow the filters (nothing is cut silently). At most 2 exports waiting per user. Files are kept 24 hours (`CRM_EXPORT_EXPIRES_HOURS`).
- **Downloads** only by the person who requested the export, and only while they still hold an export permission. The permission is checked again when the job runs: a user deactivated or downgraded in between gets no file.
- **Logged:** `export.requested`, `export.completed`, `export.failed`, `export.downloaded` (audit log), and every export is a `data_exports` row, including the report CSV.
- **Formats:** CSV (UTF-8 with BOM, formula-injection guard; plain numbers such as `+9198…` are left as they are) and XLSX, both written with openspout (already installed). Exported columns: ID, name, mobile, email, location, status, stage, source, category, temperature, assignment state, assigned to, assignment expiry, created, last contacted, next follow-up, closed, then the custom fields the user may see. Times are in the organization's timezone.
- **No chart library added** (a stack change needs your approval): dashboards use number tiles, and the pipeline uses simple labelled bars drawn with CSS.

### Tests performed (all on MySQL 8.4)
- `tests/Feature/Reports/ReportsAndExportsTest.php`: **12 tests, 319 assertions, all passing**:
  - admin report covers everyone and credits the conversion to the telecaller;
  - a manager sees only their teams' work, and a team id from another team in the URL is ignored;
  - a telecaller sees only their own numbers, no pipeline, no export;
  - report days follow the organization timezone; long ranges are shortened; bad dates fall back;
  - report CSV is forbidden to telecallers, limited to the manager's team, and logged;
  - dashboard blocks per role (telecaller, manager, admin);
  - telecallers get 403 on the export pages and requests;
  - admin export: only the requested filters are applied (unknown keys such as `organization_id` are dropped), formula cells are guarded, the file is on the private disk, the download is audited, and another user — of the same or another organization — gets 404;
  - a manager's export contains only their teams' leads;
  - row limit, empty result, bad format and the "2 waiting exports" limit;
  - an export requested before the user was deactivated is not built;
  - expired files are refused and deleted by `crm:prune-exports`.
- **Full suite: 244 passed (2,103 assertions).** Larastan level 5: no errors. Pint, ESLint, Prettier, TypeScript: clean. `npm run build`: OK.
- **Local smoke test** (demo admin): Dashboard, Reports (with dates), Exports, report CSV → 200. A real 300-lead XLSX export was requested, built by the queue worker in under a second, and downloaded (valid XLSX). `crm:prune-exports` ran without errors.

### Files
- **New:** `app/Enums/ReportLevel.php`; `app/Support/Reports/{ReportAccess,ReportScope,ReportPeriod}.php`; `app/Queries/Reports/{PerformanceReport,PipelineReport}.php`; `app/Queries/Dashboard/DashboardQuery.php`; `app/Support/Exports/{ExportAccess,ExportFiles,LeadExporter}.php`; `app/Actions/Exports/RequestLeadExport.php`; `app/Jobs/Exports/GenerateLeadExport.php`; `app/Console/Commands/PruneExports.php`; `app/Http/Controllers/Organization/{ReportController,ExportController}.php`; `resources/js/types/reports.ts`; `resources/js/components/reports/{stat-tile,bar-list,performance-table}.tsx`; `resources/js/components/leads/export-leads-dialog.tsx`; `resources/js/pages/organization/{reports,exports}/index.tsx`; `tests/Feature/Reports/ReportsAndExportsTest.php`.
- **Changed:** `config/crm.php` (`reports`, `exports`); `app/Enums/CallOutcome.php` (`CONNECTED`); `app/Queries/VisibleLeadsQuery.php` (`underTeams()`); `app/Http/Controllers/DashboardController.php`; `app/Http/Controllers/Organization/LeadController.php` (`export` prop); `routes/organization.php`; `routes/console.php`; `resources/js/pages/dashboard.tsx`; `resources/js/pages/organization/leads/index.tsx`; `resources/js/hooks/use-navigation.ts`; `resources/js/types/index.ts`; generated Wayfinder actions.

---

## Phase 8 – what was delivered (2026-12-11)

Design notes: PROJECT_ARCHITECTURE.md §5.12 and §10.2. No schema change: the tables were created in Phase 1.

### Screens
- **Lead details** has three new sections in the main column:
  - **Follow-ups**: the pending ones, with an *Overdue* badge, who they are for and who scheduled them. Each has **Complete**, **Reschedule** and **Cancel** (a reason is required). Earlier follow-ups are listed underneath, completed or cancelled, with who and when.
  - **Calls**: **Log call** records the outcome, the time (now by default; up to 30 days back), the duration, what the customer said and notes. The same form can **complete a pending follow-up** (the most overdue one is preselected) and **schedule the next one**.
  - **Notes**: add a note, or **Correct** an existing one. A correction is a new note pointing at the original. The original stays visible, marked *Corrected*.
  - The Details card now shows **Last contacted** and **Next follow-up**.
- **Follow-ups** (new sidebar entry, for everyone who works with leads):
  - Tabs **Overdue**, **Today** and **Upcoming**, with counts. "Today" uses the organization's timezone.
  - Managers and admins can switch from *Mine* to *Everyone I can see*.
  - Reviewers also get **Waiting for review**: follow-ups on leads in their review queue.
  - Every row has the same Complete / Reschedule / Cancel actions.
- **Timeline** entries: call logged (outcome, duration, time), note added or corrected (excerpt), follow-up scheduled, completed or cancelled. Times are shown in the organization's timezone.

### Background work (cron)
- New `crm:send-followup-reminders`, scheduled **every 5 minutes**, inline with a 45-second budget:
  - **Due soon**: follow-ups due within the organization's "follow-up reminder minutes" setting (30 by default; 0 turns these off).
  - **Overdue**: follow-ups past their time plus 15 minutes of grace (`CRM_FOLLOWUP_OVERDUE_GRACE`).
  - Each follow-up is announced once per kind (`reminder_sent_at`, `overdue_notified_at`), with one grouped notification per person per run. Notifications are stored in the database; the bell and e-mail come with Phase 10.
  - Suspended or terminated organizations get no reminders.

### Decisions taken in this phase (defaults; tell me to change any)
- **Who may log:**
  - a telecaller, only on a lead they are working right now;
  - managers and admins (`communications.log`), on any lead they can see.
  - This is checked again under the lead lock, so a telecaller whose lead was revoked a moment ago cannot write to it.
- **The caller and the author** are always the signed-in user. A user ID sent by the browser is ignored.
- **Who owns a follow-up:**
  - the telecaller working the lead, even when a manager schedules it;
  - otherwise the person scheduling it, for example an admin on a pool lead.
  - It moves with the lead when the lead is assigned or reassigned.
- **Follow-up time and notes cannot be edited.** *Reschedule* cancels the follow-up with the reason "rescheduled" and creates a new one (keeping the notes unless new ones are given). Follow-ups can only be scheduled on open leads, in the future, and at most 365 days ahead (`CRM_FOLLOWUP_MAX_DAYS`).
- **Scheduling does not change the lead's status** (OPEN-9).
- **Calls are logged at most 30 days back** (`CRM_CALL_MAX_BACKDATE_DAYS`) and never in the future. A call logged late does not move "last contacted" backwards.
- **Calls and notes cannot be edited or deleted** (decision L). Notes are corrected by adding a new note.
- **Who gets reminders:**
  - lead assigned: the telecaller;
  - lead waiting for review: the managers of the review's team, or the Client Admin reviewers if there is no team or no manager;
  - lead on hold: the manager holding it;
  - lead in the pool or allocated: the follow-up's owner while they can still see the lead, otherwise the Client Admin reviewers.
- **A manager whose team no longer has the lead** sees calls, notes and follow-ups up to the moment it left their teams. This is the same rule as the timeline (OPEN-6).

### Tests performed (all on MySQL 8.4)
- New `tests/Feature/Followups/CommunicationTest.php` (13 tests):
  - logging a call: the caller is forced to the signed-in user; times are converted from Asia/Kolkata to UTC; `last_contacted_at` and `next_followup_at` are updated; the next follow-up is scheduled; timeline entries are written;
  - a late call does not move `last_contacted_at` backwards;
  - validation: a future call, one too far back, an invalid outcome, a follow-up in the past or too far ahead;
  - access:
    - another telecaller and a manager of another team get 404;
    - the team manager and the admin are allowed;
    - after a revoke, the telecaller gets 404;
    - another organization's user gets 404;
  - notes: corrections are new notes and the original is unchanged; a note from another lead is refused; a blank note is refused;
  - follow-ups:
    - a call completes one and `next_followup_at` is recalculated;
    - completing twice is refused;
    - reschedule keeps the notes; cancel requires a reason;
    - another telecaller gets 404;
    - a closed lead is refused;
    - a pool follow-up moves to the telecaller who gets the lead;
  - the Follow-ups page:
    - a telecaller sees only their own, and "everyone" is ignored for them;
    - manager counts cover only their team;
    - after expiry, the follow-up is parked: it disappears for the telecaller and shows for the team manager only;
  - reminders:
    - due-soon only inside the window, and once;
    - an overdue notice once after the grace period;
    - a parked reminder goes to the team manager only;
    - due-soon reminders can be turned off;
  - the lead page props, and a timeline entry in the organization's timezone.
- Full suite: **232 tests passed (1784 assertions)**.
- Larastan level 5: no errors. Pint: clean. ESLint, Prettier and `tsc`: clean. `npm run build`: OK.
- Smoke test against the local server as the demo admin: `/followups`, `/followups?tab=today` and `/followups?tab=parked&who=all` return 200; `/leads/36` returns 200 with the new sections. `php artisan crm:send-followup-reminders` printed "Sent 0 due-soon reminders and 0 overdue notices."

### Files
- Actions:
  - `app/Actions/Communications/LogCall.php`, `AddNote.php`, `Concerns/LocksLeadForCommunication.php`;
  - `app/Actions/Followups/ScheduleFollowup.php`, `CloseFollowup.php` (complete / cancel / reschedule), `SendFollowupReminders.php`.
- Support:
  - `app/Support/Followups/NextFollowup.php`, `FollowupRecipients.php`;
  - `app/Support/Communications/CommunicationPresenter.php`.
- HTTP:
  - `app/Http/Controllers/Organization/CommunicationController.php`, `FollowupController.php`;
  - `app/Http/Requests/Organization/Communications/*` (404 before validation for invisible leads, 403 without `logCommunication`; times read in the organization's timezone).
- Notifications and console:
  - `app/Notifications/FollowupsDue.php`;
  - `app/Console/Commands/SendFollowupReminders.php`;
  - `routes/console.php` (every 5 min);
  - `routes/organization.php` (7 routes, throttled to 120 per minute).
- Changed:
  - `LeadFollowup` (completer / canceller / call relations);
  - `LeadTimelineQuery` (`cutoff()` is now public; presenters for communication events);
  - `LeadController` (`communications` prop, `last_contacted_at` / `next_followup_at` in the summary);
  - `config/crm.php` (`communications` section).
- Frontend:
  - `components/communications/{communication-panel,log-call-dialog,followup-dialogs}.tsx`;
  - `pages/organization/followups/index.tsx`;
  - `types/communications.ts`;
  - `lib/format.ts` (`toLocalInput`, `formatDuration`);
  - the lead page and the navigation.

---

## Phase 7 – what was delivered (2026-12-11)

Design notes: PROJECT_ARCHITECTURE.md §5.11 and §10.2.

### Screens
- **Review queue** (sidebar; managers and admins):
  - Two tabs: *Waiting* and *On hold*, with counts.
  - A team filter; the admin also sees the queue of reviews without a team.
  - Each row shows why the lead is there (expired, revoked, telecaller deactivated, reopened), the last telecaller and since when.
  - Tick rows to **Reassign** (chosen telecallers or a whole team in turn, with days), **Hold** (reason required), **Release hold**, or **Return to pool**.
- **Lead details → Assignment panel**: shows the open review, with the same actions. Closed leads get a **Reopen lead** button.
- **Leads list**: a new **Assigned to** filter, for example to find and revoke the leads of a telecaller who left a team.
- **Users**: deactivating someone reports how many of their leads went to review or back to the pool.
- **Teams**: removing a member warns about the leads they still hold.

### Background work (cron)
- `crm:process-assignments` runs every minute from the scheduler:
  1. Expires assignments past their time, in chunks of 500 with a 45-second budget: the assignment becomes `expired_pending_review`, the lead `pending_review`, and a review opens for the assignment's team. It is idempotent: running it late or twice is safe.
  2. Then sends expiry warnings.
- Shared hosting needs one cron line: `* * * * * php /path/artisan schedule:run`. No queue worker is involved.

### Decisions taken in this phase (defaults; tell me to change any)
- **Expiry warnings** go to each telecaller once per assignment, grouped into one notification per run. The window is the organization's "expiry warning hours" setting (24 by default), and extending an assignment re-arms the warning. They are stored now; the notification bell and e-mail come in Phase 10.
- **Reassign from review** always starts a new assignment, even for the same telecaller. The expired one becomes `expired_reviewed`. Pending and overdue follow-ups move along, and each move records the review.
- **Hold** needs a reason and puts the lead under the reviewer's name. **Release** returns it to *Waiting*.
- **Return to pool**: follow-ups stay with the lead for the next telecaller.
- **Deactivating a telecaller** (decision H): each active assignment is revoked (`user_deactivated`) and goes to its team's review queue.
- **Deactivating a manager** (OPEN-3): their open allocations go back to the pool. The same happens when a manager is removed from their **last** team (`manager_removed`); otherwise nobody could hand those leads out.
- **Telecaller removed from a team** (OPEN-5): their active leads stay with them, still supervised by the old team, until they expire or are revoked. The admin is warned and can find them with the "Assigned to" filter.
- **Reopening** (OPEN-8):
  - Reviewers who may update leads can reopen a converted or lost lead.
  - They choose an open status and give a reason. The lead goes **on hold** in their own queue: a manager's goes to the team that last worked it, or their first team; the Client Admin's goes to the admin queue. From there it is reassigned like any review.
  - This needed one schema change: reviews no longer require an ended assignment (migration `2026_12_11_100002`).
- **New-review notifications to managers** come with Phase 10. Until then the review queue shows the counts.

### Tests performed (all on MySQL 8.4)
- New `tests/Feature/Reviews/ReviewQueueTest.php` (10 tests):
  - the expiry job (states, review, system timeline entry, idempotent, an extended assignment left alone, telecaller loses access, manager keeps it);
  - expiry warnings once, and again after an extension;
  - queue scoping per manager and admin, including a cross-team decision being skipped;
  - reassign from review (new row, the review link, follow-up transfer, same telecaller allowed); bulk round-robin; the cross-team recipient refused;
  - hold, release and return to pool;
  - deactivating a telecaller; a manager leaving their last team; a telecaller leaving a team, and the "assigned to" filter;
  - reopen (permissions, open status only, on hold in the manager's team, then reassigned).
- Full suite: **219 passed (1556 assertions)**. Larastan level 5: no errors. Pint, Prettier, ESLint and `tsc`: clean. `npm run build`: OK.
- HTTP smoke test as the demo admin: `/reviews` (both tabs, admin queue), lead details, the "assigned to" filter and `/assignments` all returned 200.
- `php artisan crm:process-assignments` ran against the local database: nothing to expire in the demo data, finished cleanly.

---

## Phase 6 – what was delivered (2026-12-11)

Design notes and measurements: PROJECT_ARCHITECTURE.md §5.10.

### Screens
- **Assign leads** (sidebar; admins and managers):
  - Pick which leads (status, source, category, temperature, import, and filterable custom fields), with a live count of matching leads.
  - Pick who gets them, how many each, and for how many days, then hand them out.
  - Admins take leads from the pool. Managers take from the leads allocated to them. Recent actions are listed below.
- **Leads list**: tick leads, or a whole page, then **Assign**, **Give my allocated leads to telecallers** or **Revoke assignments**. Leads that do not qualify are skipped and counted in the message.
- **Lead details → Assignment panel**:
  - Assign, give to a telecaller, extend, reassign, revoke, or return an allocation to the pool, depending on the user's rights.
  - The full assignment history: who, which team, from when to when, extensions, how and why it ended.
  - Telecallers do not see the history.

### Who may do what
| Action | Client Admin (`assignments.manage.all`) | Sales Manager (`assignments.manage.team`) |
|---|---|---|
| Assign pool leads to telecallers | Any telecaller in an active team | — |
| Allocate pool leads to a manager | Any active manager of an active team | — |
| Distribute own allocated leads | — | To telecallers of teams they manage now |
| Extend / revoke / reassign | Any active assignment | Assignments whose team snapshot is a team they manage |
| Return allocation to the pool | Any | Their own allocations |

Telecallers must be in an active sales team to receive leads (OPEN-4). The server checks every recipient against these lists, so ids sent from the browser are never trusted.

### Ways to hand out leads
- **Selection**: chosen leads, spread in turn over the chosen telecallers.
- **Quantity**: N leads per person from the filtered list, oldest first.
- **Round-robin**: a whole team in turn. The team remembers whose turn is next across actions.
- **Manual**: one lead from its page.
- **Allocation**: to a manager; allocations do not expire (OPEN-3).

### Decisions taken in this phase (defaults; tell me to change any)
- **Runs inside the web request, no queue.** It works in chunks of 500 leads, each in its own short transaction. Measured: **5,000 leads in 4.3 s** (66 MB). The limit is **5,000 leads per action** (`CRM_ASSIGN_MAX_LEADS`). The architecture said "over ~1,000 leads: queued job", but a queued job would depend on cron on shared hosting, so it isn't needed at this speed.
- **Concurrency.** Each chunk's leads are locked and re-checked, so two people handing out the same leads never double-assign: the second person's copy is skipped and reported. A database rule (one open assignment per lead) is the safety net, and it is tested. `SKIP LOCKED` needs MySQL 8.0+ or MariaDB 10.6+; on older servers set `CRM_ASSIGN_SKIP_LOCKED=false`, and actions then wait for each other instead.
- **Duration.** The organization's "default assignment days" is the starting value; the allowed range is 1 to the maximum (365). `expires_at` is exactly days × 24 h from the moment of assignment.
- **Extend** adds days to the current expiry, or to now if it has already passed. `original_expires_at` never changes, and a reason is required.
- **Revoke** sends the lead to the review queue by default; the person revoking may choose *on hold* or *back to the pool* instead (OPEN-7). A reason is required, and the telecaller loses access immediately. Managers may also return a lead to the pool.
- **Reassign** ends the current assignment (reason "reassigned") and starts a new one, even for the same telecaller. Pending and overdue follow-ups move to the new telecaller, with a transfer record (§5.7). Follow-ups parked while a lead was in the pool move to its next telecaller in the same way.
- **Round-robin turn.** The team's turn pointer is updated at the end of each action. If two people round-robin the same team at the same second, the split can be off by one lead. Leads are never duplicated.
- **Notifications** ("N leads assigned to you") come with Phase 10. Until then, telecallers see new leads in their list.
- **Expiry processing** (moving expired assignments to review) is Phase 7. Access already ends at the exact expiry second, because it is checked against the clock (§5.4).

### Tests performed (all on MySQL 8.4)
- New `tests/Feature/Assignments/AssignmentTest.php` (14 tests):
  - selection rotation, expiry maths, organization default days and the day limits;
  - skipped leads (already taken, other organization); quantity mode with filters (oldest first); round-robin continuing across actions;
  - server-side recipient checks (other organization, no team, a manager as telecaller, managers taking pool leads, telecallers);
  - allocation then distribution limited to the manager's teams; returning an allocation;
  - extend keeping the original expiry;
  - revoke to review, hold or pool with immediate loss of access; bulk revoke skipping other teams' leads;
  - reassign moving pending and overdue follow-ups but not completed ones; parked follow-ups picked up on the next assignment;
  - the database refusing a second open assignment.
- Full suite: **209 passed (1383 assertions)**. Larastan level 5: no errors. Pint, Prettier, ESLint and `tsc`: clean. `npm run build`: OK.
- Benchmark on the local MySQL: 5,000 pool leads to 4 telecallers in one action took 4.3 s, inside a transaction that was rolled back, so the demo data is unchanged.

---

## Phase 5 – what was delivered (2026-12-11)

Design notes: PROJECT_ARCHITECTURE.md §5.9.

### Screens (sidebar: Leads, Corrections)
- **Leads list**: search (name, email, mobile digits or full number), filters for status, stage, temperature (including "not set"), assignment state, source, category, import, created date range, and every custom field marked *filterable*. Sortable, 25/50/100 per page. Each user sees only the leads they can reach (VisibleLeadsQuery).
- **Lead details**: identity, details, assignment, origin ("imported from file …" or "added by …"), custom fields, a quick status and temperature change, correction requests, and the paginated timeline.
- **Add / edit lead**: the form shows only the fields the user may change.
- **Corrections** (reviewers): pending, approved and rejected requests on leads the reviewer can see; approve, or reject with a note.
- Imports: a finished import links to "See the imported leads".

### Who may change what (decision L)
| Fields | Who |
|---|---|
| Name, mobile, email | `leads.update_identity` (Client Admin, Sales Manager). Others request a correction. |
| Location, source, category | `leads.update` |
| Status, temperature | `leads.update`, or the telecaller working the lead right now |
| Custom fields | `leads.update`: all of them. Working telecaller: only fields set to *edit* for telecallers; *hidden* fields are never sent to telecallers. |

The server enforces this. Fields a user may not change are dropped from the request, so a crafted request cannot change them (this is tested).

### Code
- Actions: `CreateLead`, `UpdateLead`, `CloseLead`, `DeleteLead`, `RequestCorrection`, `ReviewCorrection`.
- Queries: `LeadListQuery` (filters and sorting) and `LeadTimelineQuery` (the OPEN-6 restriction).
- Support: `LeadFieldAccess` (field-level rights), `LeadMobile` (normalising and the duplicate check), and `CustomFieldValueParser` / `LeadCustomValues`. Import validation now uses the same parser.
- Controllers: `LeadController` and `CorrectionController`. LeadPolicy gained `updateWorkingDetails`, `requestCorrection` and `reviewCorrections`.

### Decisions taken in this phase (defaults; tell me to change any)
- **Converting or losing a lead closes it now.** This was Phase 7 scope, done early so status changes are complete. The open assignment is closed (`lead_converted` / `lead_lost`), open reviews are closed, and pending follow-ups are cancelled with reason `lead_closed` (OPEN-8). The telecaller loses access at once. A closed lead's status cannot be changed; **reopening comes in Phase 7**.
- **OPEN-6** is implemented as recommended. A manager who reaches a lead only through a past team assignment sees the history up to the handover, plus entries made under their own teams.
- **Unreachable leads answer 404, not 403**, including on update, correction and review requests (checked before validation), so lead ids cannot be probed.
- **Delete** needs `leads.delete` (Client Admin) and a reason, and is blocked while the lead is assigned or allocated. It is a soft delete: the history stays, and the mobile number still counts as a duplicate.
- **Corrections**: one pending request per lead and field. The proposed value is validated when the request is made. Approval re-runs the duplicate check; if it fails, the request stays pending. Nobody reviews their own request. A rejection needs a note.

### Tests performed (all on MySQL 8.4)
- New `tests/Feature/Leads/LeadManagementTest.php` (13 tests):
  - list visibility per role, filters including custom fields, and search;
  - 404s within and across organizations; hidden fields; duplicate mobiles (including deleted leads);
  - a crafted telecaller request, identity audit, closing on conversion, and delete rules;
  - the correction flow (approval, duplicate re-check, rejection note, no self-review, reviewer scoping);
  - the OPEN-6 timeline.
- Full suite: **195 passed (1259 assertions)**. Larastan level 5: no errors. Pint, Prettier, ESLint and `tsc`: clean. `npm run build`: OK.
- HTTP smoke test as the demo admin: `/leads`, filtered list, `/leads/create`, lead details, edit and `/corrections` all returned 200; an unknown lead returned 404.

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
- Demo leads are all in the pool: managers and telecallers see 0 leads until an admin assigns or allocates some (**Assign leads**).
- The expiry job needs the scheduler cron line (`schedule:run` every minute). Without cron, telecallers still lose access on time, because access is checked against the clock, but leads do not reach the review queue.
- Follow-up reminders need the same cron line; without it no reminders are stored (the Follow-ups page still shows overdue items, since overdue is computed).
- Lead exports and notification e-mails need a queue worker (the cron queue drain on shared hosting). Without it exports stay *waiting* (marked failed after 2 hours) and e-mails are not sent; in-app notifications still appear.
- Mail is set to `log` locally; the real SMTP settings go in the server's `.env` (see `.env.production.example`).
- Existing reviews in the local database had never been announced; the first `crm:send-review-alerts` run may notify reviewers about them once.
- `maatwebsite/excel` is now unused (exports use openspout). It can be removed in Phase 12 with your approval.
- **Team-scoped aggregates** (manager dashboard ~3.5 s, manager reports ~2 s, manager follow-ups for the whole team ~2 s at 400k calls / 120k follow-ups in one team pair). The team of a call or follow-up is only known through its assignment, so every row is joined. Fix when needed: store `team_id` on calls and follow-ups (a schema change; proposed, not done) or summary tables (OPEN-16). All numbers are from a slow local Windows machine, so production MySQL should be faster.
- **Lead counts** on the admin lead list cost ~0.1–0.15 s per 200k leads (an exact total is shown). Past a few million leads per organization, switch to an estimated total.
- **CSP** does not yet restrict script/style sources (needs nonces through Vite and a browser check of every page).
- Reports read the history tables directly. Fine at the expected scale; if an organization grows to millions of calls, add summary tables (OPEN-16).
- The test suite takes ~3 minutes, mostly because every test organization is provisioned with roles, statuses and sources; acceptable for now, revisit if it grows.
- `php artisan pail` (live log viewer in `composer run dev`) does not run on Windows; start the dev servers without it — `npx concurrently "php artisan serve" "php artisan queue:listen --tries=1 --timeout=0" "npm run dev" --names=server,queue,vite` — and read `storage/logs/laravel.log`.

## Next steps
1. ~~Product owner reviews Phase 10.~~ Done. Still useful to try locally:
   - assign leads to a telecaller, then sign in as that telecaller: the bell shows "N leads were assigned to you";
   - change the e-mail choices under **Settings → Notifications** (e-mails are written to `storage/logs/laravel.log` locally);
   - revoke an assignment to the review queue and run `php artisan crm:send-review-alerts`: the team manager is notified;
   - as the platform admin (needs 2FA): **Support access** → open access to the demo organization, look around, end it; then, as the demo Client Admin, see the notification and the `support.*` entries in the **Audit log**.
2. Product owner reviews Phase 11 and 11b. To try 11b: log out, open http://127.0.0.1:8000/, click **Register**, fill the form, then open the verification link from `storage/logs/laravel.log`. As `admin@demo-matrimony.test` → **Users** → **Log in as** on a telecaller → **Return to my account**.
   Phase 11: Nothing new to click; to re-run the checks: `php artisan test --filter="RouteIsolationSweepTest|PermissionMatrixTest|SecurityHeadersTest"`.
3. Product owner reviews Phase 12. To try it locally: open http://127.0.0.1:8000/deploy and enter the `CRM_DEPLOY_KEY` from your local `.env`.
4. First live deployment: follow `DEPLOYMENT.md` (cPanel Git clone of the `production` branch → `.env` → `/deploy` → cron).

- **Shared-host specifics are still unverified** (OPEN-1). The `/deploy` health checks report them on the real server: PHP version and extensions, `proc_open`, upload limits, cron.
- The `production` branch on GitHub holds the built app. Never edit it by hand; it is rewritten by `crm:release --push`.
