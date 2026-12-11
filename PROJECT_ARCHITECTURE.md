# Codex CRM – Technical Architecture

**Status:** Revision 2 — **APPROVED 2026-12-10** (open questions 2–12 resolved with the recommended defaults; see §14)
**Last updated:** 2026-12-10
**Business rules:** see `REQUIREMENTS.md` (Part 2 overrides Part 1). **Progress:** see `PROJECT_PROGRESS.md`.

Markers used below: **[OPEN-n]** = a schema-level question still awaiting a decision (listed in §14).

---

## 1. Technology stack (revised 2026-12-10 — see "Version decision" below)

> **Version decision (2026-12-10):** Windows Smart App Control on the development PC blocks the unsigned extension DLLs of a newly downloaded PHP 8.4, and the product owner chose to use the PHP already installed (XAMPP PHP 8.2.12) rather than install a new runtime. Laravel 13 requires PHP ≥ 8.3, so the product owner approved **Laravel 12** (decision A's exception clause). Consequences:
> - Spatie Permission **v6** and Laravel Excel **3.1** (v7/v8 and v4 need PHP ≥ 8.3).
> - Laravel 12 receives security fixes until ~Feb 2027 and PHP 8.2 until 31 Dec 2026 → a **Laravel 13 / PHP 8.4 upgrade is planned** (tracked in `PROJECT_PROGRESS.md`). Code avoids deprecated APIs so the upgrade stays small.
> - `composer.json` pins `config.platform.php = 8.2.12` so dependencies stay installable on the dev PC and on a PHP 8.2–8.4 host.

| Layer | Choice | Notes |
|---|---|---|
| Runtime | **PHP 8.2.12** (XAMPP) locally; PHP 8.2–8.4 on the host | Upgrade to 8.4 planned. |
| Framework | **Laravel 12** (latest 12.x) | Starter kit: `laravel/react-starter-kit` at commit `8f79a71` (2026-03-16), the last Laravel 12 revision. |
| Frontend | React 19.2, TypeScript 5, Tailwind CSS v4, Inertia v2 (`inertiajs/inertia-laravel ^2`, `@inertiajs/react ^2.3`), Vite 7 | From the starter kit, together with shadcn/Radix UI components; `sonner` added for toasts. |
| Auth | Laravel Fortify (from the starter kit): login, password reset, 2FA | **Public registration disabled.** |
| Routing in TS | Laravel Wayfinder (from the starter kit) | Typed route helpers. |
| Database | **MySQL 8.4.9 LTS** (Windows noinstall build, `C:\dev\mysql84`, port **3307**), InnoDB, utf8mb4 | XAMPP MariaDB 10.4 is **not** used. Schema also kept compatible with MySQL 8.0+ / MariaDB 10.6+ for the shared host. |
| Permissions | `spatie/laravel-permission` **v6** (latest 6.x) — **teams mode on** | Same teams-mode table structure as v8 (§7). |
| Excel/CSV | `openspout/openspout` **4.28** for imports (streaming); `maatwebsite/excel` **3.1** kept for exports | Decided in Phase 4 after the benchmark in §10.4, approved 2026-12-11. |
| Phones | `propaganistas/laravel-phone` (latest supporting PHP 8.2), `libphonenumber-js` (frontend) | E.164 storage, validation per country. |
| Queue / cache / session | **database** drivers | Required by shared hosting; can switch to Redis later through `.env` alone. |
| Tests / quality | PHPUnit (starter kit default), Larastan, Pint | Tests run against a separate MySQL database `codex_crm_test`. |
| Extra npm packages | `@tanstack/react-table`, `date-fns` + `@date-fns/tz`, `recharts`, `libphonenumber-js` | |

**Not used:** stancl/tenancy (per-tenant databases aren't needed), spatie/activitylog (a custom tenant-aware log is simpler), Horizon/Redis/Reverb (not available on shared hosting — the design allows adding them later).

---

## 2. System architecture

```
Browser ── React 19 + TS + Tailwind v4 pages (Inertia v3) ── role-aware layout, DataTables, forms, polling
   │
   ▼  session auth + CSRF
HTTP:  auth → EnsureAccountActive → ResolveTenant (+ Spatie team id) → [SupportModeReadOnly]
       → Controller (thin) → FormRequest (tenant-aware rules) → Policy → Action (DB transaction)
       → Query classes (always scoped) → API Resources (explicit props only)
Events → Listeners: lead_activities timeline · audit_logs · notifications (dispatched after commit)
   │
   ▼
MySQL 8.4 (single database, organization_id on every tenant table)
   ▲
Cron (every minute) → php artisan schedule:run
       ├── in-process scheduled jobs: expire assignments, expiry warnings, follow-up reminders, cleanup
       └── queue drain: queue:work --stop-when-empty --max-time=50  (imports, bulk assignment, mail, exports)
```

**Code organization rules**
- **Actions**: one business operation per class, wrapped in a transaction (e.g. `AssignLeadsAction`, `ReassignLeadAction`). Controllers, jobs and commands all call the same Actions.
- **Policies**: decide record-level access.
- **Query classes**: decide visibility in lists, dashboards and reports (e.g. `VisibleLeadsQuery`). This is the *single* place where lead visibility is defined.
- **Events/Listeners**: handle side effects (timeline, audit, notifications), dispatched `afterCommit`.
- **Short jobs:** every queued job is short (≤ ~20 s of work), chunked, idempotent and resumable. This is essential under shared hosting.

---

## 3. Multi-tenancy (shared database, `organization_id`)

| Concern | Mechanism |
|---|---|
| Resolution | `ResolveTenant` middleware takes the organization **from the authenticated user only** and stores it in the `TenantContext` singleton. It also calls `setPermissionsTeamId($orgId)` for Spatie. |
| Automatic scoping | `BelongsToOrganization` trait: adds the **strict** `OrganizationScope`, auto-fills `organization_id` on create, refuses creation without a context or for another organization, makes `organization_id` immutable, and refuses writes in a read-only (support) context. |
| Scope exceptions | `users` and `audit_logs` use the **lenient** scope: unfiltered before a tenant is known (login, platform screens), filtered once it is. `roles` has **no** global scope (see §3.1). |
| Fail-closed | If there's no tenant context and no explicit platform bypass, the scope adds `WHERE 1 = 0` (no rows), never "all rows". |
| Route model binding | Scoped, so a record from another organization returns 404. `ResolveTenant` is placed in the middleware priority list **before `SubstituteBindings`** (after authentication), otherwise bindings would resolve before the tenant is known. |
| Validation | `TenantExists` / `TenantUnique` rules. Plain `exists:` / `unique:` rules are banned for tenant tables (enforced by a test that scans FormRequests). |
| Jobs | Every job carries `organization_id`, and the `WithTenantContext` job middleware restores the context. Scheduler jobs iterate organizations explicitly. |
| Platform access | Platform staff have no tenant context. Any read of organization data happens through an audited **support session** (§9), which sets a read-only tenant context. |
| Integrity | `organization_id` is copied onto all child tables. Actions verify that parent and child belong to the same organization. |
| Isolation tests | An automated test calls every tenant route with another organization's IDs and expects 404/403. |

---

### 3.1 Implementation findings from Phase 1 (2026-12-10)

1. **Roles must not be tenant-scoped.** Spatie caches every permission together with *all* of its roles. With a tenant scope on `Role`, the cache was built with one organization's roles only, and permission checks silently failed in every other organization. Role tenant safety is enforced instead by: explicit `Role::forOrganization()` / `Role::systemRole()` queries; `User::getStoredRole()`, the single choke point for every Spatie role resolution, which throws `TenantMismatchException` for another organization's role or a mismatched permission context; and Spatie's own `organization_id` filter on the role pivot. A regression test covers this.
2. **Middleware order matters.** Laravel runs `SubstituteBindings` before appended web middleware, so the tenant middleware is registered in the priority list ahead of it (see the table above).
3. **No self-service account deletion.** The starter kit's "delete my account" feature was removed. Users are deactivated by administrators and never deleted, so their history keeps its author.
4. **Frontend build on this PC.** Smart App Control blocks Rollup's newest native binary, so `package.json` overrides `rollup` with the official `@rollup/wasm-node` build. Output is identical; builds are a little slower.

### 3.2 Authentication and authorization as implemented (Phase 2, 2026-12-10)

**Request pipeline (web routes):** `StartSession` → `auth` (where required) → `EnsureAccountActive` → `ResolveTenant` → `SubstituteBindings` → area middleware → controller → Policy. The two custom middleware are in the priority list ahead of route binding, so a blocked account never reaches a bound model and bound tenant models resolve inside the right organization.

| Piece | Responsibility |
|---|---|
| `Support/Auth/AccountAccess` | The one rule for "may this account be signed in": active user; for organization staff, an active organization. Used at login and on every request. |
| Fortify `authenticateUsing` | Login (also the 2FA path). Account-status messages only after a correct password. |
| `EnsureAccountActive` | Signs out deactivated users and users of suspended organizations on their next request. |
| `SessionTerminator` + model events | On user deactivation/deletion and organization suspension/termination/deletion (after commit): deletes stored sessions and clears remember-me tokens. |
| `EnsureOrganizationUser` (`organization`) | Organization routes: organization staff whose tenant context equals their organization. |
| `EnsurePlatformUser` (`platform`) | `/platform` routes: platform staff; 2FA required when `crm.security.platform_requires_two_factor` (default on). |
| Spatie `permission:` middleware | Per-route organization permission. |
| `can:platform.*` | Per-route platform ability (Gates). |
| `Queries/VisibleLeadsQuery` | The only definition of lead visibility (§5.4, §5.8); fails closed. |
| `Policies/LeadPolicy` | Record-level abilities built on `VisibleLeadsQuery` + permission; writes denied in a read-only context. |

**Visibility details fixed in implementation:**
- Rule 2 of §5.8 (open allocation to me) and rules 1 and 3 belong to `leads.view.team`; the telecaller rule belongs to `leads.work`. A user holding both gets the union.
- Rule 3 uses the teams the user manages **now**: a manager who leaves a team stops seeing its leads; a team's managers keep seeing leads their team handled after the lead moved to another team ([OPEN-6] limits *what* they see inside such leads; that is applied when lead details are built in Phase 5).
- Telecaller access requires a non-null `expires_at` in the future (telecaller assignments always expire).

**UI:** shared props carry `auth.kind`, `auth.roles`, `auth.permissions`, `auth.platformAbilities` and `organization`; the React navigation filters one central list by them. This is presentation only — every route and record is authorized on the server.

### 3.3 Administration as implemented (Phase 3, 2026-12-10)

**Shape:** thin controllers → FormRequest (validation, tenant-scoped `exists`/`unique` via `TenantRule`) → one Action class per change (`app/Actions/{Organizations,Users,Roles,Teams,LeadConfig,CustomFields}`), each in one transaction and each writing an audit entry (`AuditLogger::changes()` records only the attributes that changed). The organization is always taken from the tenant context or the route-bound record, never from the request body.

**Privilege rules (`App\Support\Permissions\PrivilegeGuard`):**
- A user may grant (in a custom role) or assign (via a role) only permissions they hold themselves. Exception: holders of the locked *Client Admin* system role may grant any organization permission — their own role deliberately lacks narrow permissions such as `leads.work`, but they must be able to hand them out.
- Non-admins cannot manage users who hold permissions they lack.
- The *Client Admin* role cannot be edited or deleted; system roles cannot be renamed or deleted; a role with holders cannot be deleted.
- The organization must keep at least one active Client Admin. Demoting or deactivating one locks the organization row first, so two simultaneous requests cannot remove the last two admins.
- Users cannot deactivate themselves or set their own password here (they use profile settings).

**Users:** one role per user (`syncRoles`). The admin sets the initial password (invitation e-mails come later). Email is unique across the whole platform, because login is by email alone. Deactivating, or setting a password, ends that user's sessions (Phase 2 `SessionTerminator`). Moving a deactivated telecaller's assignments into the review queue is Phase 7.

**Sales teams:** `team_members` is the membership history; it is never deleted. Removing a member closes the row (`removed_at`, `removed_by`). Adding a telecaller who is already in another team closes that membership first ("moved"). A telecaller needs `leads.work` and a manager needs `leads.view.team`. The user row is locked while a member is added, and the unique index on active memberships is the final guard against duplicates.

**Lead configuration:** slugs are fixed once created (imports and reports refer to them). Built-in statuses keep their stage and cannot be deactivated; built-in sources (`manual`, `csv_import`) cannot be deactivated. A status already used by leads cannot change stage. Exactly one default status exists, and it must be open and active; choosing a new default clears the old one, and the default cannot be switched off directly.

**Custom fields:** the key and type are fixed once any lead has a value. Removing an option archives it rather than deleting it, so old values still display. Select fields keep at least one active option. Fields are archived and restored, never deleted. Keys that clash with built-in lead columns are reserved.

**Platform:** creating an organization (code, business type, profile, settings, first Client Admin) is one transaction that also provisions the default roles, statuses and sources. Suspending or reactivating an organization requires a reason, is audited, and suspension ends all its users' sessions.

## 4. Organizations, sales teams, managers, telecallers

```
Platform (Codex) ── platform users (users.platform_role = super_admin; organization_id NULL)
   │
   └── Organization (tenant) ── users (organization_id NOT NULL)
          │                         └─ Spatie roles scoped to this organization
          │                            (Client Admin, Sales Manager, Telecaller, + custom roles)
          └── Sales teams (teams)
                 └── team_members (with history: joined_at / left_at)
                        ├─ member_role = manager    (a manager may manage many teams; a team may have many managers)
                        └─ member_role = telecaller (at most ONE active team per telecaller — enforced by the DB)
```

Key ideas:
1. **A Spatie role says *what* a user may do. Sales-team membership says *which* leads that applies to.** A Sales Manager role grants "manage team leads". Their active `team_members` rows with `member_role = manager` define which teams that covers.
2. **History is never lost when people move.** Membership rows are closed (`left_at`), never deleted. Every assignment stores a **team snapshot** (`lead_assignments.team_id`), so "which team handled this lead, and when" is permanent even after someone changes team.
3. **One active team per telecaller** is enforced by a unique index on a generated column (§6.2), not only by code.
4. A manager's authority is based on their *current* manager memberships. If they stop managing Team A, they lose Team A access. Managing Team B never grants access to Team A's records (decision E).

---

## 5. Lead ownership and assignment lifecycle

### 5.1 Ownership principle
**The organization owns the lead. The lead owns its history** (calls, notes, follow-ups, activities, custom values). People get **time-limited access** through an assignment. Reassignment moves the access, never the data. Nothing is copied, so nothing is duplicated, and original authors are always preserved.

### 5.2 Lead states (`leads.assignment_state`)

```
                 ┌───────────── return to pool ◀─────────────────────────────┐
                 ▼                                                            │
            available ──allocate to manager──▶ allocated ──distribute──┐     │
                 │                                │ (manager)          │     │
                 └──────────assign to telecaller──┴────────────────────▼     │
                                                                  assigned ──┤ expiry / revoke / user deactivated
                                                                    ▲   │    ▼
                                                     reassign ──────┘   │  pending_review ──hold──▶ on_hold
                                                     (new assignment)   │       │  ▲                  │
                                                                        │       │  └──── review again ─┘
                                                                        │       └──reassign──▶ assigned
                                         status → Converted / Lost ─────┴──────────────────────▶ closed
```

| State | Meaning | Who can see / act |
|---|---|---|
| `available` | In the organization pool | Client Admin (and anyone with `leads.view.all`) |
| `allocated` | Given to a Sales Manager to distribute | That manager + Client Admin |
| `assigned` | Active telecaller assignment | Telecaller (until expiry), the managers of the assignment's team, Client Admin |
| `pending_review` | Assignment ended, waiting for a manager decision | The reviewing team's managers, Client Admin |
| `on_hold` | Manager put it aside; not assignable | Same as above |
| `closed` | Converted or Lost | Client Admin, managers of teams that handled it; never auto-returned to the pool |

### 5.3 Assignment records (`lead_assignments`) — one table for the whole history

| `kind` | Assignee | Expires? | Typical end |
|---|---|---|---|
| `manager_allocation` | Sales Manager | **[OPEN-3]** (recommended: no expiry) | `distributed` (manager gave it to a telecaller), `revoked`, `returned` |
| `telecaller` | Telecaller | Yes: `expires_at = assigned_at + duration_days × 24h` (exact; 3 days = 72 h) | `expired_pending_review` → `expired_reviewed`, `revoked`, `closed` (converted/lost) |

**Assignment statuses:** `active`, `expired_pending_review`, `expired_reviewed`, `revoked`, `distributed`, `returned`, `closed`.
Every record also stores `end_reason`, `ended_by`, `ended_at`, `previous_assignment_id` (the chain), and `review_id` (the review that created it, if any).

**Database guarantee:** at most **one open record per lead**. An open record is `active` or `expired_pending_review`. This is enforced by a `UNIQUE` index on a generated column (§6.4). Row locks are the first defence; this constraint is the safety net.

### 5.4 Access rule ("immediate revocation")
A telecaller can see or act on a lead only if:
`lead.current_assignment.kind = telecaller AND assignee_id = me AND status = active AND expires_at > NOW()`.

This is checked **against the clock on every request**, so access ends at the exact expiry second even if cron is late, runs only every 5–15 minutes, or the queue is stopped. Cron only does the bookkeeping afterwards: changing statuses, creating reviews and sending notifications.

### 5.5 Workflows (each is one Action and one transaction)

| Action | Who | Effect |
|---|---|---|
| **Assign** (manual, selection, quantity, round-robin) | Client Admin → any active telecaller in a team; Manager → telecallers of teams they manage | Locks the leads (`FOR UPDATE`; quantity mode uses `SKIP LOCKED`), re-checks `available`/`allocated`, inserts assignments in chunks of ~500, updates the lead pointer and state, writes activities, sends one notification per telecaller per batch. More than ~1,000 leads runs as a queued job. |
| **Allocate to manager** | Client Admin | `kind = manager_allocation`, lead → `allocated`. |
| **Distribute** | Manager | Closes the allocation (`distributed`) and creates a telecaller assignment with `previous_assignment_id` pointing to the allocation. |
| **Extend** | Admin / authorized Manager | Updates `expires_at` (`original_expires_at` is never changed), increments `extension_count`, writes an `assignment_extended` activity with the old and new expiry and the reason. Reason is required. |
| **Revoke** | Admin / authorized Manager | Assignment → `revoked`. The lead goes to the review queue by default; the person revoking can also choose hold or return to pool directly **[OPEN-7]**. Reason is required. |
| **Early reassign / review reassign** | Admin / authorized Manager | `ReassignLeadAction` (§5.6). |
| **Expire** | Scheduler (every minute) | `active` & `expires_at <= now` → `expired_pending_review`; lead → `pending_review`; creates a `lead_reviews` row (team = assignment's team snapshot; no team → Client Admin queue); notifies the team's managers (grouped). Idempotent: it only touches rows still `active`. |
| **Hold** | Reviewer | Review → `on_hold`, lead → `on_hold`, `held_by` = reviewer. Reason is required. |
| **Return to pool** | Reviewer | Review → `returned_to_pool`, old assignment → `expired_reviewed`, lead → `available`. Pending follow-ups stay parked until the next assignment. |
| **Convert / Lose** | Telecaller or above, on a visible lead | Status → won/lost stage. Open assignment → `closed` (`end_reason` lead_converted / lead_lost), lead → `closed`. Pending follow-ups → **[OPEN-8]**. |
| **Deactivate user** | Client Admin | The user's sessions are deleted. Active telecaller assignments → `revoked` (`end_reason` user_deactivated) and go to review. Active manager allocations → returned to the pool **[OPEN-3]**. History is untouched. |
| **Re-assign same telecaller** | allowed | Always creates a **new** assignment row. |

### 5.6 `ReassignLeadAction` (used for early reassign, review reassign and manager distribution)
1. Lock the lead, its open assignment and the review (if any). Re-check states so two managers can't act at once.
2. Validate: actor authorized for the assignment's team; new telecaller active, same organization, in a team the actor manages (or any team if the actor is Client Admin).
3. Close the old assignment (`expired_reviewed` or `revoked`) with reason and actor; mark the review `reassigned`.
4. Insert the new assignment (`previous_assignment_id`, `review_id`, new team snapshot).
5. Update the lead: `current_assignment_id`, `assignment_state = assigned`, `held_by = NULL`.
6. **Transfer pending follow-ups** (§5.7).
7. Write activities and the audit entry. After commit, notify the new telecaller ("Lead X reassigned to you, with N pending follow-ups").

### 5.7 Follow-up transfer
```
pending = lead_followups WHERE lead_id = X AND status = 'pending'   -- includes overdue ones
INSERT INTO lead_followup_transfers (... from_user, to_user, from_assignment, to_assignment, transferred_by, reason ...)
       SELECT ... FROM pending
UPDATE lead_followups SET assigned_to = :new_user, assignment_id = :new_assignment WHERE id IN (pending)
```
- `scheduled_at`, `notes`, `created_by`, `origin_assignment_id` and `created_at` are **never modified**.
- Completed and cancelled follow-ups are never selected, so they stay historical.
- "Overdue" is **computed** (`pending AND scheduled_at < now`), never stored. Overdue follow-ups therefore can't be missed by the transfer.
- While a lead is `pending_review` or `on_hold`, its pending follow-ups are parked: invisible to the former telecaller and visible to the reviewers. Due reminders go to the reviewing managers.

### 5.8 Manager visibility (decision E)
A manager can see a lead if **any** of these is true:
1. It is in a review whose `team_id` is one of their currently managed teams.
2. It is allocated to them (`manager_allocation`, `assignee_id = me`, open).
3. Any assignment of the lead (current or past) has `team_id` in their currently managed teams.

What they see inside a lead they reach through rule 3 only (their team handled it in the past, but it's now with another team) is **[OPEN-6]**. Recommendation: the full history up to the point the lead left their team, plus everything created under their team's assignments, but not records created later under other teams.

**As implemented (Phase 5):** `LeadTimelineQuery` applies this recommendation. For a Team-scope manager whose teams are not the lead's current team, allocation holder or open review, activities are limited to `team_id IN (my teams) OR created_at <= MAX(COALESCE(ended_at, NOW()))` of their teams' assignments of the lead. The lead page shows a note when history is cut.

### 5.9 Lead management (as implemented in Phase 5)
- **Field rights** are decided in one place, `LeadFieldAccess`: identity needs `leads.update_identity`; details need `leads.update`; status and temperature need `leads.update` or an active working assignment (`LeadPolicy::updateWorkingDetails`); custom fields follow `telecaller_access` for working telecallers. `LeadRequest` validates and passes on only allowed keys.
- **`UpdateLead`** locks the lead row and applies identity, details, custom fields, temperature and status, in that order. Status goes last because a won/lost stage calls `CloseLead` inside the same transaction. Every real change writes a timeline entry; identity changes also write `lead.identity_updated` to the audit log. A unique-key race on the mobile number becomes the normal duplicate error.
- **`CloseLead`** (Phase 7 scope, done early) closes the open assignment or allocation (`lead_converted` / `lead_lost`) and open reviews, cancels pending follow-ups (`lead_closed`, OPEN-8), and sets `closed_at`, `converted_at`, `assignment_state = closed` and `current_assignment_id = NULL`. Closed leads refuse status changes until reopening exists (Phase 7).
- **Unreachable leads answer 404.** The form requests check `view` in `authorize()`, before validation runs.
- **Corrections**: `RequestCorrection` normalises the proposal and checks for duplicates up front; it allows one pending request per lead and field, under a lead row lock. `ReviewCorrection` locks the request, refuses self-review, applies the change through `UpdateLead` (so history, audit and duplicate checks run again), and writes `correction.approved` / `correction.rejected` to the audit log.
- **Lists** are built by `LeadListQuery` on top of `VisibleLeadsQuery`. A custom-field filter is an `EXISTS` subquery on `lead_custom_field_values` for filterable fields the user can see.

### 5.10 Assignment engine (as implemented in Phase 6)
- **`AssignmentAuthority`** is the only place that decides who may hand out leads and to whom (see the table in PROJECT_PROGRESS.md, Phase 6). Recipients are always looked up from its lists; request ids are never trusted. Support sessions are read-only, so they cannot assign.
- **`AssignLeads`** handles assign, allocate and distribute in selection, quantity and round-robin mode; one action is one `lead_assignment_batches` row.
  1. Candidate ids come from `VisibleLeadsQuery` (selection) or `LeadListQuery` with the user's filters (quantity), narrowed to the source state: `available` for the pool, or `allocated` with an open allocation to the actor for distribution. They are read in id order with a cursor.
  2. Each chunk of `crm.assignments.chunk_size` (500) runs in its own transaction:
     - `SELECT … FOR UPDATE SKIP LOCKED`, re-checking the state;
     - close the allocation being distributed, **before** inserting, because of the one-open-assignment rule;
     - bulk `INSERT` the assignments;
     - `UPDATE leads JOIN lead_assignments` to set the pointer and state;
     - set-based follow-up transfer (`FollowupTransfer`);
     - bulk `INSERT` of timeline entries.
  3. One audit entry per action: `leads.assigned` or `leads.allocated`.
  4. Measured: 5,000 leads in 4.3 s. The per-action cap is `crm.assignments.max_leads_per_action` (5,000). No queue is used.
- **Per-lead actions** (`ExtendAssignment`, `RevokeAssignment`, `ReassignLead`, `ReturnAllocation`) lock the lead row, then its current assignment, re-check the state, and fail with "reload the page" if someone else changed it first. Each writes one timeline entry and one audit entry.
- **Revoke destinations:**
  - review: a pending `lead_reviews` row (trigger `revoked`, team = the assignment's snapshot), lead `pending_review`;
  - hold: the review is created `on_hold`, `held_by` = the revoker;
  - pool: lead `available`, pointer cleared.
  For review and hold the pointer stays on the ended assignment, which carries the team snapshot.
- **Round-robin**: telecallers of the team in user-id order, starting after `teams.rr_last_user_id`, which is updated after the action.

### 5.11 Expiry and review queue (as implemented in Phase 7)
- **`ExpireAssignments::chunk()`**, run by `crm:process-assignments` per organization:
  - `SELECT … FROM leads JOIN lead_assignments … FOR UPDATE SKIP LOCKED` over active telecaller assignments past `expires_at`, re-checked;
  - then set-based updates: assignment → `expired_pending_review` (`end_reason` expired, `ended_at`), bulk `INSERT` of reviews (team = snapshot), lead → `pending_review`, and system timeline entries (`user_id` NULL);
  - the transaction retries up to 3 times on deadlock. The lead's pointer stays on the expired assignment.
- **Review decisions** (`ReassignFromReview`, `HoldReview` hold/release, `ReturnReviewToPool`) lock lead, then review, and refuse a review that is no longer pending or on hold. Deciding settles an `expired_pending_review` assignment to `expired_reviewed`. This must happen before a new assignment is inserted, because that status counts as open for the one-open-assignment rule.
- **Who reviews**: `AssignmentAuthority::reviews()` and `canReview()`. `reviews.manage.all` covers every review, including team NULL; `reviews.manage.team` covers reviews whose team is one they manage now. Reassigning also needs assignment rights, because recipients come from `telecallers()`.
- **Reopen** (OPEN-8) creates a review with trigger `reopened`, status `on_hold`, `assignment_id` NULL (now nullable), and the team chosen as described in PROJECT_PROGRESS.md. The lead's pointer is cleared and `held_by` is set to the reopener.
- **People leaving**: `EndUserAssignments` is called from `ChangeUserStatus::deactivate` and `RemoveTeamMember`, in the same transaction.

### 5.12 Calls, notes and follow-ups (as implemented in Phase 8)
- **Access:**
  - `LeadPolicy::logCommunication`, checked in the form requests (an invisible lead returns 404 before validation);
  - checked again inside the transaction, after `SELECT … FOR UPDATE` on the lead (`LocksLeadForCommunication`). Revoke and expiry lock the same row, so they serialize with logging.
- **Calls** (`LogCall`):
  - `user_id` is always the actor; `assignment_id` is the lead's current assignment pointer;
  - `last_contacted_at` only moves forward;
  - optionally completes one pending follow-up of the same lead (`lead_call_id` set) and schedules the next, all in one transaction.
- **Notes** (`AddNote`) are insert-only. A correction is a new row with `corrects_note_id`, which must belong to the same lead; the activity is `note_corrected`. There are no update or delete routes.
- **Follow-ups:**
  - `ScheduleFollowup` sets `assigned_to` to the active telecaller assignment's assignee, otherwise the actor. `assignment_id` is that active telecaller assignment or NULL; `origin_assignment_id` is the lead's pointer.
  - `CloseFollowup` handles complete, cancel and reschedule. Reschedule is cancel (`cancel_reason = rescheduled`) plus a new follow-up, because `scheduled_at` and `notes` are immutable.
  - Closed leads refuse scheduling.
  - `NextFollowup::refresh()` recomputes `leads.next_followup_at` (the earliest pending) in the same transaction.
- **Times:** forms send `datetime-local` values, which are read in the organization's timezone and stored in UTC.
- **History window:** `LeadTimelineQuery::cutoff()` also limits calls, notes and follow-ups for a manager whose team no longer has the lead (OPEN-6).
- **Work list** (`FollowupController::index`):
  - every query is limited to `VisibleLeadsQuery::for(user)`;
  - *mine* means `assigned_to = user`;
  - *parked* means pending follow-ups on leads with an open review in `AssignmentAuthority::reviews(user)`;
  - today's bounds are computed in the organization's timezone.
- **Reminders:**
  - `crm:send-followup-reminders` runs every 5 minutes. It finds organizations without a tenant, then works inside each one.
  - `SendFollowupReminders` locks a batch of rows (`reminder_batch`, 1000), marks them, then notifies. Recipients come from `FollowupRecipients` (§5.7: reviewers for parked follow-ups).
  - Users are not tenant-scoped, so recipient lookups filter `organization_id` explicitly.

### 5.13 Dashboards, reports and exports (as implemented in Phase 9)
- **Report scope** (`ReportAccess` → `ReportScope`): widest of `reports.organization` (everyone; optional team filter), `reports.team` (the teams the user manages now; filter limited to those) and `reports.own` (the user alone). A team id in the request can only narrow the scope. Fails closed (inactive user, wrong tenant → nothing).
- **Periods** (`ReportPeriod`): whole days in the organization's timezone, queried as UTC `[start, end)`. Default: month to date. Maximum `crm.reports.max_range_days` (366).
- **PerformanceReport** (aggregates only, plain query builder with explicit `organization_id` filters):
  - assigned = telecaller assignments started; calls / connected (`CallOutcome::CONNECTED`) / talk time by caller; follow-ups completed by completer; overdue now by current owner; converted / lost from `closed` timeline entries;
  - team scoping uses the team recorded on the assignment the work happened under (`lead_assignments.team_id`, `lead_activities.team_id`), so managers see work done for their teams only (OPEN-6 rule);
  - conversions are credited to the telecaller of the current assignment at closing, else the closer; distinct leads.
- **PipelineReport:** leads created in the period by status / stage / source / temperature. Organization level: all leads (or `VisibleLeadsQuery::underTeams()` for one team); team level: `underTeams(managed teams, + own allocations)`; own level: none.
- **DashboardQuery:** blocks per permission (own work for `leads.work`; scope totals and leaderboard for organization/team report levels; review and correction queue counts).
- **Exports (decision M):**
  - `ExportAccess::scope()`: `exports.organization` → organization, `exports.team` → team, otherwise none; always none in a read-only (support) tenant context. Checked at request, in the job, and at every download.
  - Lead export = `LeadListQuery` (so `VisibleLeadsQuery`) with whitelisted filter keys; team scope adds `underTeams(managedTeamIds, user)`.
  - `RequestLeadExport`: per-user lock; max `max_open_per_user` waiting; counts rows first and refuses 0 or more than `max_rows` (no silent truncation); creates `data_exports` (pending) and audits `export.requested`; queues `GenerateLeadExport`.
  - `GenerateLeadExport` (TenantAware, 1 try, 300 s): re-checks the requester, never widens scope, writes CSV/XLSX with openspout in `chunk_size` chunks to `exports/{org}/{uuid}.{ext}` on the private disk, sets `expires_at` (+`expires_hours`), audits `export.completed` / `export.failed`.
  - Download: requester only (others 404), still permitted, completed and unexpired; increments `download_count`, audits `export.downloaded`.
  - The report CSV is streamed directly but also logged as a `data_exports` row (`performance_report`) and audited.
  - `crm:prune-exports` (hourly): expired → file deleted, status `expired`; pending/processing older than `stale_minutes` → `failed`.

---

### 5.14 Hardening and performance (as implemented in Phase 11)
- **Visibility query shape.** `VisibleLeadsQuery` expresses each rule as an uncorrelated subquery on an indexed table: allocation → `leads.id IN (lead_assignments by assignee)`; team → `leads.id IN (lead_assignments by organization_id, team_id)` and `IN (lead_reviews …)`; telecaller → `leads.current_assignment_id IN (active, unexpired telecaller assignments of the user)`. Rules are OR-ed only when there is more than one. Every subquery also filters `organization_id`, on top of the outer `leads.organization_id` filter and the global scope.
- **Report aggregates** join `lead_assignments` only when the scope is a team. Three aggregates carry `USE INDEX` hints (period-bounded indexes), because MySQL otherwise picks group-ordered indexes that scan all history.
- **Isolation guard rails in tests.** The route table itself is swept: every organization route with a record parameter is called by another organization's admin with real foreign ids (must be 403/404, with no row changed in the victim organization); area middleware is asserted on every route; and a role × page matrix is both derived from each route's middleware and pinned per default role.
- **Security headers** (`SecurityHeaders`, web group): nosniff, `X-Frame-Options: DENY`, `strict-origin-when-cross-origin`, `Permissions-Policy`, COOP `same-origin`, CSP `frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'`. HSTS only over HTTPS with `crm.security.hsts`.
- **Measured scale:** 200k leads, 400k calls, 500k timeline entries in one organization. Telecaller pages 0.1–0.26 s, admin pages ≤ 1.5 s, and team-scoped manager aggregates 2–3.5 s; the next step there is `team_id` on calls and follow-ups, or summary tables (OPEN-16).

### 5.15 Self-registration and "Log in as" (Phase 11b)
- **Self-registration** (`/register`, guest, throttled, honeypot, `crm.registration.enabled`) calls the same `CreateOrganization` action as the platform, with no actor and an unverified admin email. The organization is active at once; the organization area and dashboard require `verified`. Admin- and platform-created accounts are verified on creation.
- **"Log in as"** (`App\Support\Auth\Impersonation`): the Client Admin's id is stored in the session key `impersonator_id` and the guard logs in as the target. `GuardImpersonation` (web group, after `ResolveTenant`) re-validates the admin on every request and blocks `settings/*` writes and `user/*` (Fortify account endpoints). `AuditLogger` adds `impersonated_by` to every entry. The Login listener ignores these switches. Targets are limited to active, non-Client-Admin users of the admin's own organization; route binding keeps other organizations' users at 404.

### 5.16 Deployment console and releases (Phase 12)
- **`/deploy`** (`routes/deploy.php`, `DeployController`) is registered through the `then:` callback of `withRouting`, **outside the web group**. Its only middleware are `EncryptCookies`, `AddQueuedCookiesToResponse` and `SecurityHeaders`. Without a session, database or Inertia, it works on a server with no tables yet. `preventRequestsDuringMaintenance` exempts `deploy` and `deploy/*`.
- **Gate** (`App\Support\Deploy\DeployAccess`):
  - Exists only with `crm.deploy.key` of at least `min_key_length` characters, compared with `hash_equals`.
  - Failed attempts are counted per IP in the **file** cache store.
  - Unlock state lives in an encrypted cookie `{expires, token, key-fingerprint (HMAC of the key with APP_KEY)}` with path `/deploy`, SameSite=Strict and HttpOnly.
  - Actions require `_deploy_token` to equal the cookie's token. This is CSRF protection without a session.
- **Actions** (`DeployActions`): a fixed map from name to artisan steps, run with `Artisan::call` (no `proc_open`). The URL segment is only a lookup key. A file-cache lock allows one run at a time. Results go through the file cache (pull-once) for post-redirect-get.
- **Checks** (`DeployChecks`): read-only, each wrapped so that a failure is a red row, never an error page. Secrets are reported as set or unset only.
- **Logging:** `storage/logs/deploy.log` always, and `AuditLogger` (organization null) when the database is reachable.
- **Releases** (`crm:release`):
  - Stage the needed files, then run `composer install --no-dev` and a boot check.
  - Then either write a zip, or with `--push` commit to the `production` branch through a separate git dir (`storage/app/releases/production.git`, work tree = staging) and push it to `origin`. The source checkout and `master` are never touched.

## 6. Database schema

Conventions:
- `BIGINT UNSIGNED` primary keys.
- UTC `TIMESTAMP`s. The application timezone is UTC and the DB session timezone is forced to `+00:00`.
- Statuses are `VARCHAR` mapped to PHP backed enums (no MySQL `ENUM` columns).
- utf8mb4.
- History tables are append-only with `RESTRICT` on delete.
- Organizations, users, leads and configuration rows are soft-deleted or archived, never hard-deleted (except the retention purge, §11).

### 6.1 Platform and identity
| Table | Purpose | Key columns / constraints |
|---|---|---|
| `business_types` | Configurable business types (Matrimony, E-commerce, Other) and optional default custom-field templates | `name`, `slug` UQ, `default_custom_fields` JSON NULL, `is_active` |
| `organizations` | Tenants | `business_type_id` FK, `name`, `code` UQ (immutable), `email`, `phone`, `address`, `timezone` (default `Asia/Kolkata`), `default_country` (default `IN`), `settings` JSON (default assignment days, expiry-warning hours, reminder lead time…), `status` (`active`/`suspended`/`terminated`*), `suspended_at`, `terminated_at`, `purge_after`, `created_by`, soft deletes. *`terminated` exists only for the retention policy (§11). |
| `users` | All people who log in | `organization_id` FK NULL, `platform_role` NULL (`super_admin`; extensible), `name`, `email` UQ (global), `phone`, `password`, `status` (`active`/`inactive`), `deactivated_at`, `deactivated_by`, `last_login_at`, `last_login_ip`, Fortify 2FA columns, soft deletes. **CHECK: exactly one of `organization_id` / `platform_role` is set.** Index `(organization_id, status)`. |
| `roles` (Spatie) | Organization-scoped roles | + `organization_id` (Spatie team key), `is_system` bool, `system_key` (`client_admin`/`sales_manager`/`telecaller`/NULL), `description`. UQ `(organization_id, name, guard_name)`. |
| `permissions` (Spatie) | Global catalogue of **organization-level** permissions, seeded from code | + `group`, `label`, `description`. Platform permissions are **not** stored here (§7). |
| `model_has_roles`, `model_has_permissions`, `role_has_permissions` (Spatie) | Role and permission assignments | Spatie standard; the pivots carry a non-null `organization_id` in their primary key (verified in the v8 migration stub). |
| `support_sessions` | Audited read-only platform access to one organization | `platform_user_id` FK, `organization_id` FK, `reason` (required), `ticket_reference` NULL, `started_at`, `expires_at`, `ended_at`, `ip_address`, `user_agent`. Index `(organization_id, started_at)`. |

### 6.2 Sales teams
| Table | Purpose | Key columns / constraints |
|---|---|---|
| `teams` | Sales teams | `organization_id`, `name`, `description`, `is_active`, `rr_last_user_id` (round-robin pointer), soft deletes. UQ `(organization_id, name)`. |
| `team_members` | Membership **with history** | `organization_id`, `team_id` FK, `user_id` FK, `member_role` (`manager`/`telecaller`), `joined_at`, `left_at` NULL, `added_by`, `removed_by`. Generated `active_flag = IF(left_at IS NULL, 1, NULL)` → **UQ `(team_id, user_id, active_flag)`** (no duplicate active membership). Generated `active_telecaller_user_id = IF(member_role='telecaller' AND left_at IS NULL, user_id, NULL)` → **UQ** (one active team per telecaller). Indexes `(user_id, member_role, left_at)`, `(team_id, member_role, left_at)`. |

### 6.3 Lead configuration (per organization)
| Table | Purpose | Key columns / constraints |
|---|---|---|
| `lead_statuses` | Configurable statuses, each mapped to a fixed **stage** that drives business logic | `organization_id`, `name`, `slug`, `stage` (`open`/`won`/`lost`), `is_system` (New, Converted, Lost cannot be deleted or re-staged), `is_default`, `color`, `sort_order`, `is_active`. UQ `(organization_id, slug)`. Seeded: New, Contacted, Follow-up, Interested (open); Converted (won); Lost (lost). **[OPEN-9]** |
| `lead_sources` | Configurable sources | `organization_id`, `name`, `slug`, `is_system` (CSV Import, Manual Entry), `is_active`. UQ `(organization_id, slug)`. |
| `lead_categories` | Organization-specific classification | `organization_id`, `name`, `slug`, `color`, `sort_order`, `is_active`. UQ `(organization_id, slug)`. **[OPEN-10]** one category per lead (recommended) or many? |
| `custom_field_definitions` | Organization-specific fields (§8) | `organization_id`, `entity` (`lead`; extensible), `key` (immutable), `label`, `type`, `options` JSON, `validation` JSON, `is_required`, `is_filterable`, `is_importable`, `telecaller_access` (`hidden`/`read`/`edit`), `sort_order`, `archived_at`. UQ `(organization_id, entity, key)`. |

*Temperature* stays a fixed PHP enum (`hot`, `warm`, `cold`, `junk`). Dashboards and reports across all organizations depend on it, so it is intentionally not configurable.

### 6.4 Leads, imports, assignments
| Table | Purpose | Key columns / constraints |
|---|---|---|
| `leads` | The customer record. Owns all history. | `organization_id`, `lead_import_id` FK NULL (set null), `lead_source_id` FK, `lead_category_id` FK NULL, `lead_status_id` FK, `temperature` NULL, `name`, **`mobile_e164`** (NOT NULL), `mobile_country` CHAR(2), `mobile_raw`, `email`, `location`, `assignment_state`, `current_assignment_id` FK NULL, `held_by` FK NULL, `closed_at`, `closed_reason`, `converted_at`, `last_contacted_at`, `next_followup_at`, `created_by`, soft deletes. **UQ `(organization_id, mobile_e164)`** (soft-deleted leads still count as duplicates). Indexes `(organization_id, assignment_state, created_at)`, `(organization_id, lead_status_id)`, `(organization_id, temperature)`, `(organization_id, lead_category_id)`, `(organization_id, email)`, `(organization_id, next_followup_at)`. |
| `lead_custom_field_values` | Typed custom-field values (§8) | `organization_id`, `lead_id` FK, `field_id` FK, `value_string` VARCHAR(255), `value_text` TEXT, `value_number` DECIMAL(18,4), `value_date` DATE, `value_datetime`, `value_boolean`, `value_json` (multi-select). **UQ `(lead_id, field_id)`**. Indexes `(field_id, value_string)`, `(field_id, value_number)`, `(field_id, value_date)`. |
| `lead_imports` | Import history and progress | `organization_id`, `uploaded_by`, `lead_source_id`, `original_filename`, `stored_path` (private disk), `file_hash`, `file_type`, `status` (`uploaded`/`mapping`/`validating`/`ready`/`importing`/`completed`/`failed`/`cancelled`), `column_mapping` JSON (incl. custom fields), counters (`total_rows`, `valid_rows`, `imported_count`, `duplicate_in_file_count`, `duplicate_existing_count`, `invalid_count`, `failed_count`), `last_processed_row` (resume point), `batch_id`, `started_at`, `completed_at`. |
| `lead_import_rows` | Per-row staging and permanent error history (replaces `lead_import_errors`) | `organization_id`, `lead_import_id` FK cascade, `row_number`, `raw_data` JSON, normalized values, `status` (`valid`/`invalid`/`duplicate_in_file`/`duplicate_existing`/`imported`/`failed`), `errors` JSON, `lead_id` NULL (created lead or existing duplicate). UQ `(lead_import_id, row_number)`. Indexes `(lead_import_id, status)`, `(lead_import_id, mobile_e164)`. Valid/imported rows are pruned after completion; problem rows are kept. |
| `lead_assignment_batches` | One row per bulk assign/allocate action (reports, grouped notifications) | `organization_id`, `created_by`, `method` (`manual`/`selection`/`quantity`/`round_robin`/`allocation`), `duration_days`, `lead_count`, `filters` JSON, `status`, `created_at`. |
| `lead_assignments` | **Complete assignment history** | `organization_id`, `lead_id` FK, `kind` (`manager_allocation`/`telecaller`), `assignee_id` FK users, `assigned_by` FK, `team_id` FK NULL (team snapshot), `batch_id` NULL, `previous_assignment_id` self-FK NULL, `review_id` NULL, `duration_days` NULL, `assigned_at`, `expires_at` NULL, `original_expires_at` NULL, `extension_count`, `status`, `ended_at`, `ended_by`, `end_reason`, `expiry_warning_sent_at`. Generated **`open_lead_id = IF(status IN ('active','expired_pending_review'), lead_id, NULL)` STORED → UQ**. Indexes `(assignee_id, kind, status, expires_at)`, `(status, expires_at)`, `(team_id, lead_id)`, `(lead_id, assigned_at)`. |
| `lead_reviews` | Manager review queue (renamed from `lead_reassignment_requests`, because it now has 3 outcomes) | `organization_id`, `lead_id`, `assignment_id` FK **UQ** (the assignment that ended), `trigger` (`expired`/`revoked`/`user_deactivated`), `team_id` NULL (NULL = Client Admin queue), `previous_user_id`, `status` (`pending`/`on_hold`/`reassigned`/`returned_to_pool`/`closed`), `decided_by`, `decided_at`, `decision_reason`, `new_assignment_id` NULL. Index `(organization_id, team_id, status)`. Each decision (including hold → later reassign) also creates a `lead_activities` row. |

`leads.current_assignment_id` and `lead_assignments.lead_id` reference each other. The FK on `leads.current_assignment_id` is added in a later migration, after both tables exist.

### 6.5 Communication
| Table | Purpose | Key columns / constraints |
|---|---|---|
| `lead_calls` | Call log, separate from notes | `organization_id`, `lead_id`, `assignment_id` NULL, `user_id` (caller; immutable), `called_at`, `duration_seconds`, `outcome`, `customer_response`, `notes`, `provider`/`external_call_id`/`recording_url` NULL (reserved for telephony; not used in MVP). Indexes `(lead_id, called_at)`, `(organization_id, user_id, called_at)`. |
| `lead_notes` | **Immutable** notes | `organization_id`, `lead_id`, `assignment_id` NULL, `user_id`, `body`, `corrects_note_id` self-FK NULL (corrections are new notes). There are no update/delete endpoints. Index `(lead_id, created_at)`. |
| `lead_followups` | Scheduled follow-ups | `organization_id`, `lead_id`, `origin_assignment_id` (immutable), `assignment_id` (current), `created_by` (immutable), `assigned_to` (current), `scheduled_at` (immutable), `notes` (immutable), `status` (`pending`/`completed`/`cancelled`), `completed_at`, `completed_by`, `completion_notes`, `cancelled_at`, `cancelled_by`, `cancel_reason`, `lead_call_id` NULL, `reminder_sent_at`, `overdue_notified_at`. Indexes `(assigned_to, status, scheduled_at)`, `(lead_id, status)`, `(organization_id, status, scheduled_at)`. |
| `lead_followup_transfers` | Audit of every transfer | `organization_id`, `followup_id` FK, `lead_id`, `from_user_id`, `to_user_id`, `from_assignment_id`, `to_assignment_id`, `review_id` NULL, `transferred_by`, `transferred_at`, `reason`. Indexes `(followup_id)`, `(lead_id)`. |
| `lead_correction_requests` | Telecaller requests to change identity fields (decision L) | `organization_id`, `lead_id`, `requested_by`, `field` (`name`/`mobile`/`email`/`custom:{key}`), `current_value`, `proposed_value`, `reason`, `status` (`pending`/`approved`/`rejected`), `reviewed_by`, `reviewed_at`, `review_note`. Index `(organization_id, status)`. Approving a mobile change re-runs the duplicate check. |

### 6.6 History, exports, notifications, framework
| Table | Purpose | Key columns / constraints |
|---|---|---|
| `lead_activities` | Lead timeline (append-only, event pointers, not copies) | `organization_id`, `lead_id`, `user_id` NULL (system), `assignment_id` NULL, `team_id` NULL (snapshot, for decision E), `type`, `subject_type`/`subject_id` NULL, `properties` JSON (old/new, reason), `support_session_id` NULL, `created_at`. Indexes `(lead_id, created_at)`, `(organization_id, type, created_at)`. |
| `audit_logs` | System-wide audit (users, roles, settings, exports, support access, deletions) | `organization_id` NULL, `user_id` NULL, `support_session_id` NULL, `action`, `auditable_type`/`auditable_id`, `old_values` JSON, `new_values` JSON, `ip_address`, `user_agent`, `created_at`. Indexes `(organization_id, created_at)`, `(auditable_type, auditable_id)`, `(support_session_id)`. |
| `data_exports` | Logged exports (decision M) | `organization_id`, `requested_by`, `type`, `scope` (`organization`/`team`), `filters` JSON, `status`, `row_count`, `file_path`, `file_size`, `completed_at`, `expires_at`, `download_count`, `last_downloaded_at`. |
| `notifications` | Laravel database notifications | Standard. Notification payloads carry `organization_id`; links are re-authorized when opened. |
| `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens` | Laravel framework | The database session driver lets us force logout on deactivation. `cache_locks` backs `withoutOverlapping`. |

**Delete behaviour summary:**
- `RESTRICT` from all history tables to leads, users and organizations.
- `CASCADE` only from `lead_import_rows` to `lead_imports`, and from Spatie pivots.
- `SET NULL` from `leads.lead_import_id`.

---

## 7. Permissions architecture (Spatie v8, teams mode)

**Verified in the package source (v8.6.1, and identically in the installed v6.25):**
- With `teams = true`, `roles` gets a nullable team column, and `model_has_roles` / `model_has_permissions` get a **NOT NULL** team column inside their primary keys.
- `permissions` has no team column, so permissions are global.
- We set `team_foreign_key = 'organization_id'`. Spatie's "team" therefore always means **organization**, and the word "team" in our code always means a **sales team**.

**Two separate authorization layers:**

| | Platform layer | Organization layer |
|---|---|---|
| Who | `users.platform_role IS NOT NULL` (Platform Super Admin) | `users.organization_id IS NOT NULL` |
| Mechanism | `users.platform_role` + Laravel **Gates** (`platform.organizations.manage`, `platform.stats.view`, `platform.support.access`, `platform.business_types.manage`, `platform.audit.view`) | Spatie roles and permissions scoped by `organization_id` |
| Why | Spatie teams mode requires a non-null organization ID on every role assignment, and platform staff have none. Keeping platform powers out of the Spatie tables also means **no organization role can ever be granted a platform permission**, by construction. | |
| Routes | `/platform/*` (platform middleware) | Organization routes (tenant middleware) |

There is one login (Fortify, with 2FA available for everyone). A database CHECK constraint guarantees a user is either platform staff or organization staff, never both or neither.

**Organization permission catalogue** (defined in code and seeded; orgs can't invent permissions, only combine them into roles):

| Group | Permissions |
|---|---|
| Organization | `organization.settings.manage`, `lead_config.manage` (statuses/sources/categories), `custom_fields.manage`, `audit.view` |
| Users & roles | `users.view`, `users.manage`, `roles.manage` |
| Sales teams | `teams.view`, `teams.manage` |
| Imports | `imports.create`, `imports.view` |
| Lead visibility | `leads.view.all`, `leads.view.team`, `leads.work` (receive telecaller assignments; act on own active leads) |
| Lead editing | `leads.create`, `leads.update`, `leads.update_identity`, `leads.delete` |
| Assignment | `assignments.manage.all`, `assignments.manage.team` (assign, allocate, distribute, extend, revoke, reassign) |
| Review | `reviews.manage.all`, `reviews.manage.team` |
| Communication | `communications.log` (calls/notes/follow-ups on visible leads, for non-telecallers) |
| Corrections | `corrections.request`, `corrections.review` |
| Exports & reports | `exports.organization`, `exports.team`, `reports.organization`, `reports.team`, `reports.own` |

**Scope = permission + sales-team membership.** For example, `leads.view.team` means "leads whose assignments belong to the teams where I am an *active manager*". A custom role therefore needs no special code. The Policy uses the widest scope the user holds: `.all` beats `.team`, which beats an active assignment.

**Default roles** (seeded for each organization when it is created, `is_system = true`, cannot be deleted):

| Capability | Client Admin | Sales Manager | Telecaller |
|---|:-:|:-:|:-:|
| Org settings, lead config, custom fields, audit | ✅ | — | — |
| Users & roles | ✅ | view (`users.view`) | — |
| Sales teams | ✅ | view | — |
| Import | ✅ | — | — |
| Lead visibility | all | team | own active |
| Create / update lead | ✅ | ✅ team | status, temperature, editable custom fields |
| Edit identity fields | ✅ | ✅ team | request correction |
| Delete (soft) | ✅ | — | — |
| Assign / allocate / extend / revoke / reassign | all | team | — |
| Review queue | all | team | — |
| Log calls / notes / follow-ups | ✅ | ✅ | ✅ own active leads |
| Export | organization | team | — |
| Reports | organization | team | own |

**Privilege-escalation guards:**
- A user can only grant permissions they hold themselves.
- The Client Admin system role's permissions are locked.
- Every organization must keep at least one active Client Admin.
- Every role or permission change is audited.
- The Spatie permission cache is cleared after each change.

---

## 8. Custom fields architecture

- **Definitions** (`custom_field_definitions`) belong to an organization.
  - Types: `text`, `textarea`, `number`, `decimal`, `date`, `datetime`, `boolean`, `select`, `multi_select`, `email`, `url`, `phone`.
  - `options` holds select choices as `{key, label, archived}`.
  - `validation` holds min/max/length.
  - Flags: `is_required`, `is_filterable`, `is_importable`, `telecaller_access`.
- **Values** (`lead_custom_field_values`): one row per lead per field, stored in the **typed column** that matches the field type. Example: Matrimony "Age" goes in `value_number`, "Education" (select) in `value_string`, E-commerce "Order value" in `value_number`.
- **Why typed rows instead of one JSON column:** each field gets its own index, so filters like "age between 25 and 30" or "order value > 5000" are indexed range queries. Values are type-validated, reports can group by field, and it behaves identically on MySQL and MariaDB (JSON indexing differs between the two engines).
- **Rules:**
  - `key` and `type` can't change once values exist.
  - Fields and options are archived, not deleted, so history still renders.
  - Required fields are enforced on manual create/edit. On import they are only enforced if mapped. **[OPEN-11]**
- **Validation** is built dynamically from definitions inside FormRequests and the import row validator. It is the same code path everywhere.
- **Import** column mapping can target custom fields with `is_importable`.
- **Templates:** `business_types.default_custom_fields` can pre-create a starter field set when a Matrimony or E-commerce organization is created. The organization can then edit it.
- **History:** every value change writes a `custom_field_changed` activity with the old and new value.
- **Multi-select** filtering uses `JSON_CONTAINS` on `value_json`. This is acceptable at expected scale, and can be moved to a child table later if it becomes slow.

---

## 9. Platform support access (decision N)
- By default platform users see only **aggregate statistics** (counts per organization). Platform queries use explicit aggregate Query classes, never the tenant models.
- **Starting support mode:**
  1. Choose an organization and enter a reason (plus an optional ticket reference).
  2. A `support_sessions` row is created with an expiry (default 60 minutes).
  3. A **read-only** tenant context is set.
- **Enforced in support mode:**
  - Middleware rejects every non-GET request.
  - Policies deny all write abilities.
  - Exports are disabled.
  - Every page view writes an `audit_logs` row linked to the session.
- Support sessions are listed in the organization's own audit log, visible to its Client Admin. **[OPEN-14]**
- **As implemented (Phase 10):**
  - Support is a **separate area** (`/platform/support/{session}/…`, `SupportViewController`), not the client's screens: overview (profile, numbers, teams, lead configuration), users, imports + audit log (actions only), and a one-lead lookup by exact ID or mobile with masked contact details and event-only history. No lead lists, call/note text, exports or writes.
  - `StartSupportSession` (ability `platform.support.access`, reason ≥ 10 chars, optional ticket): ends the user's previous open session, creates `support_sessions` (`crm.support.session_minutes`, 60), audits `support.started` for the organization, notifies its audit viewers (always e-mailed).
  - `EnterSupportSession` middleware (`support`): owner only (404), open only (else redirect), GET/HEAD only (403); sets `TenantContext` read-only with the session id; audits `support.viewed` (route + query) linked to the session; shares `support` (organization, expiry) with the page.
  - Read-only enforcement: no write routes; `BelongsToOrganization` refuses create/update/delete in a read-only context; `Gate::before` denies every ability not starting with `view` or `platform.` while read-only.
  - `EndSupportSession`: `ended_at` + `support.ended`.

---

## 10. Shared-hosting design (decision C)

### 10.1 What we must verify on the actual hosting plan (before Phase 12; ideally now)
| Capability | Why it matters | If unavailable |
|---|---|---|
| PHP 8.4 (CLI **and** web, same version) | Laravel 13 needs ≥ 8.3 | Laravel 13 needs 8.3 at minimum. If even 8.3 is missing, we must change host or plan. |
| MySQL 8.4 (or 8.0+ / MariaDB 10.6+) | Generated-column UNIQUE, `SKIP LOCKED`, CHECK | Schema is written for compatibility with all three. Tests run against the host's engine/version. |
| Cron, 1-minute interval | Scheduler, queue drain | With a 5–15 minute minimum, access is still revoked on time (§5.4), but bookkeeping, notifications and imports are slower. |
| `proc_open` / `exec` enabled | `Schedule::command()` spawns processes | Use `Schedule::job()` / `Schedule::call()` (in-process) and a separate cron line for `queue:work`. |
| SSH access | Running migrations and artisan | Without SSH: a deploy step that runs migrations via a one-off cron entry. SSH is strongly preferred. |
| Composer / Node on server | Dependency install, asset build | **Not required:** we ship `vendor/` and `public/build/` in the deployment package built locally or in CI. |
| Document root can point to `/public` | Security (`.env` must never be web-reachable) | Fallback: a subdomain pointed at `/public`, or the documented `public_html` layout with the app outside the web root. |
| `upload_max_filesize` / `post_max_size` | Import file size | Show the limit in the UI; recommend CSV for large files (CSV is 3–5× smaller than XLSX). |
| Process CPU/memory/time limits | Long jobs get killed | All jobs are short, chunked and resumable (§10.3). |
| Outgoing mail limits (per hour) | Email notifications | Queue mail, batch into digests, respect the rate limit with throttling. |

### 10.2 Cron layout
```
* * * * *  php /path/artisan schedule:run
* * * * *  php /path/artisan queue:work database --stop-when-empty --max-time=50 --memory=256 --tries=3
```
Import jobs set their own `$timeout` (300 s) for the single read pass of a large XLSX, so no `--timeout` is needed on this line. Two overlapping drains are safe: each import holds a cache lock while a job works on it.

The second line is only needed if `proc_open` is disabled. Otherwise the scheduler starts the queue drain with `withoutOverlapping`. **As implemented (Phase 12):** `CRM_QUEUE_VIA_SCHEDULER=true` (the default) makes `schedule:run` start `queue:work --stop-when-empty --max-time=50 --memory=256 --tries=3` every minute, in the background and without overlapping. A `crm:scheduler-heartbeat` entry writes a timestamp to the file cache, which the `/deploy` health check reads.

| Schedule | Task |
|---|---|
| every minute | `crm:process-assignments`: `ExpireAssignments` (in-process, 45 s budget, batches of 500), then expiry warnings (`SendExpiryWarnings`). **Implemented in Phase 7.** |
| every 5 min | `crm:send-review-alerts`: tells reviewers about leads newly in the review queue, once each, grouped per reviewer. **Implemented in Phase 10.** |
| every 5 min | `crm:send-followup-reminders`: due-soon reminders (organization setting `followup_reminder_minutes`; 0 = off) and overdue notices (after `overdue_grace_minutes`), each once per follow-up, grouped per person. **Implemented in Phase 8.** |
| hourly | `crm:prune-exports`: expired export files deleted, unfinished exports failed. **Implemented in Phase 9.** Stale import cleanup, expired support sessions closed (later phases) |
| daily | `crm:prune-notifications` (02:30; read after 90 days, all after 180). **Implemented in Phase 10.** Lead/assignment consistency check, prune import rows, retention purge (§11) — later phases |

### 10.3 Queue job design rules
- Each job performs ≤ ~20 s of work and is **idempotent** (safe to retry).
- Each job is **resumable**: it saves its progress, e.g. `lead_imports.last_processed_row`.
- Jobs run in Bus batches, and progress is shown to the user through Inertia polling.
- No HTTP request ever processes more than one chunk.

### 10.4 Import pipeline
1. **Upload** (HTTP, fast): store on the private disk, compute a hash, create `lead_imports`.
2. **Analyse** (job): read the header and the first 20 rows, then build a mapping suggestion.
3. **Mapping** (UI): map columns to name, mobile, email, location, source, category and custom fields.
4. **Validate** (chunked jobs): stream rows into `lead_import_rows` with normalization (libphonenumber, org default country), validation, duplicate-in-file and duplicate-existing checks.
5. **Preview** (UI): counts plus paginated valid and invalid rows.
6. **Confirm → import** (chunked jobs): `INSERT IGNORE`-style inserts on `(organization_id, mobile_e164)`, which makes concurrent imports race-safe. Custom values are inserted and rows are marked `imported` or `duplicate_existing`.
7. **Finish:** summary, error report download (CSV of problem rows), notification to the uploader.

**Reader engine — decided 2026-12-11.** Benchmark on the development PC, PHP 8.2, `memory_limit=128M`, files of 8 columns:

| Rows | CSV (fgetcsv) | XLSX: raw ZipArchive + XMLReader | XLSX: openspout | XLSX: PhpSpreadsheet (Laravel Excel) |
|---|---|---|---|---|
| 10k | 0.1 s | 0.7 s | 6.8 s | 2.9 s **per 1,000-row chunk** → ~30 s |
| 50k | 0.6 s | 4.1 s | 23.7 s | 11–15 s per chunk → ~10 min |
| 100k | 1.3 s | 6.6 s, 22 MB | 28 s (OPcache+JIT) – 43 s, 20 MB | 26–28 s per chunk, 56 MB → ~45 min |

PhpSpreadsheet re-opens the whole file for every chunk, so it cannot work within shared-hosting time limits. The product owner chose **openspout** over a home-made reader. Two findings shaped the implementation:
- openspout's default shared-strings cache assumes 12 KB per string and falls back to a file cache that thrashes. On the 100k file it ran for over 5 minutes. `App\Support\Imports\SharedStringsCacheFactory` sizes the in-memory cache from the real uncompressed `sharedStrings.xml`, using at most half of `memory_limit`.
- Spreadsheet readers cannot jump to a row. Resuming by re-reading from the top made each 15 s job slower than the last: around row 38,000 a job managed only about 500 new rows. So the file is now read **once** into an internal CSV, and later jobs resume from a byte offset in it (see "As implemented" below).

**As implemented (Phase 4):**
- **Upload** (HTTP): only `.xlsx` and `.csv` are accepted. Old `.xls` files get a "save as .xlsx or .csv" message. The extension and the content are both checked (zip with `xl/workbook.xml`, or text without NUL bytes). The file is stored under `imports/{organization}/` on the private disk with a SHA-256 hash; uploading the same file again shows a warning. The header row (the first non-blank row) and 10 sample rows are read straight away, so the mapping screen never re-opens the file.
- **Mapping:** targets are name and mobile (both required), email, location, category, and every active importable custom field (required ones must be mapped). Suggestions come from the header names. A source is chosen.
- **Validation job (`StageImportRows`):**
  - *Prepare:* one pass writes `…rows.csv` (row number + cells) and enforces `crm.imports.max_rows`.
  - *Stage:* chunks of 500 are normalized by `RowNormalizer`. Mobiles go to E.164 with the organization's default country. Email, length limits, category and custom-field types are checked: options are matched by key or label, dates accept DD/MM/YYYY, YYYY-MM-DD and Excel serial numbers, booleans accept yes/no. Each chunk is stored with its byte offset.
  - *Finish:* SQL marks duplicates within the file (the first row wins), then rows matching existing leads (deleted ones too), and the import becomes `ready`.
- **Preview:** counts and paginated rows per status. The mapping can be changed; the prepared file is reused.
- **Import job (`ImportLeadRows`):** chunks of 500 are written with `INSERT IGNORE` on `(organization_id, mobile_e164)`, then one `UPDATE … JOIN` links each row to its lead. Rows whose lead was created by someone else meanwhile become `duplicate_existing`. Custom values are inserted in bulk. New leads get the default status, the chosen source, assignment state `available`, and `created_by` set to the uploader. At the end, the counters are set, the imported staging rows are deleted, and both files are deleted.
- **Every job:** runs in the organization's tenant context; holds a per-import cache lock; works for at most `crm.imports.job_seconds` (15) and then re-queues itself; writes each chunk and its cursor in one transaction; re-checks the import's status under a row lock, so a cancel stops it at the next chunk. `failed()` marks the import failed and deletes its files. Leads already created stay.
- **Who sees what:** `imports.view` shows history and counts only. Row data (sample, preview, problem report) needs `imports.create`, because it can contain any customer in the file; this keeps manager visibility (§5.8) intact.
- **Problem report:** a streamed CSV with a UTF-8 BOM. It contains the original columns plus the result and problem. Cells starting with `= + - @` are prefixed with `'` (CSV-injection guard). Every download is audited (decision M).
- **Audit:** `import.uploaded`, `import.mapping_saved`, `import.mapping_reopened`, `import.started`, `import.completed`, `import.cancelled`, `import.failed`, `import.error_report_downloaded`.
- **Measured end to end** (100k-row XLSX, worker at 128 MB started cron-style with `--stop-when-empty --max-time=50`): upload 5.5 s, validation 3.6 min (4 cron runs), lead creation 65 s (1 cron run), no failed jobs.
- **Not yet:** lead-timeline entries for imported leads (the lead keeps `lead_import_id`; the Phase 5 timeline shows "imported from …"); a notification to the uploader (Phase 10); hourly cleanup of abandoned imports (§10.2; needs the scheduler).

### 10.5 Path to VPS/cloud later
These are `.env` changes, not code changes:
- `QUEUE_CONNECTION=redis` plus Supervisor/Horizon
- `CACHE_STORE=redis`
- Reverb for real-time notifications (the polling hook is written so it can be swapped)

---

## 11. Notifications, retention, timezones, phones
- **Notifications:** Laravel Notifications on the `database` and `mail` channels, queued and dispatched after commit. Bulk events produce one notification per user per batch. The UI polls the unread count every 60 s.
- **As implemented (Phase 10):**
  - `CrmNotification` base: `ShouldQueue`, `afterCommit()`; `database` always, on the `sync` connection (`viaConnections`) so the bell is immediate; `mail` when `NotificationPreferences::wantsMail()` (per-type user choice in `users.notification_preferences`, defaults in `NotificationTypes`; `support_access` is always mailed), through the queue.
  - Stored data holds counts, ids, file names and times only. `NotificationPresenter` turns it into title, body and link for the bell, the page and e-mail.
  - `Notify::users()` sends only to active users of the notification's own organization (explicit `organization_id` filter).
  - Types: `leads_assigned`, `assignments_expiring`, `followups_due_soon`, `followups_overdue`, `reviews_waiting` (cron, `lead_reviews.notified_at`), `correction_reviewed`, `import_finished`, `export_finished`, `support_access`.
  - Bell: shared prop `notifications.unread`, then `GET /notifications/summary` (JSON, throttled) every `poll_seconds` while the tab is visible; `GET /notifications/{id}/open` marks read and redirects (own notifications only; others 404).
  - Queue tenancy: the `JobProcessing` / `JobProcessed` context reset applies only to non-`sync` connections, so an in-process job (such as storing a notification) never clears the caller's tenant context.
- **Retention:**
  - Active organizations keep everything.
  - Leads are soft-deleted (admin only), and a soft-deleted mobile still blocks duplicates.
  - **Terminated organizations:** `terminated_at` + `purge_after` (platform-configurable, e.g. 90 days). A daily job hard-deletes the organization's data in chunks after that date, writing a platform audit record. **[OPEN-15]**
- **Timezones:** stored in UTC. Display, "today", and reports use `organizations.timezone`. Durations are exact hours (decision F).
- **Phones:**
  - Input can be in any format.
  - It is parsed with the organization's default country (`IN`) unless it has a `+` prefix.
  - Stored as `mobile_e164`, `mobile_country` and `mobile_raw`.
  - Displayed with `libphonenumber-js` in national or international format.
  - Invalid numbers are rejected (and listed in the import report).

---

## 12. Folder structure
```
app/
├── Actions/        Assignments/ (AssignLeads, AllocateToManager, DistributeLeads, ExtendAssignment,
│                   RevokeAssignment, ExpireAssignment, ReassignLead)   Reviews/ (HoldLead, ReturnToPool)
│                   Followups/ (Schedule, Complete, Cancel, TransferPending)   Leads/ (CreateLead, ChangeStatus,
│                   CloseLead, UpdateCustomFields)   Imports/   Users/ (DeactivateUser)   Teams/   Roles/   Support/
├── Enums/          AssignmentKind, AssignmentStatus, LeadAssignmentState, LeadStage, LeadTemperature,
│                   ReviewStatus, FollowupStatus, CallOutcome, ImportStatus, ImportRowStatus,
│                   CustomFieldType, OrganizationStatus, UserStatus, PlatformRole, TeamMemberRole
├── Events/  Listeners/  Notifications/  Policies/
├── Http/Controllers/  Platform/ · Leads/ · Imports/ · Assignments/ · Reviews/ · Followups/ · Teams/ ·
│                      Users/ · Roles/ · Reports/ · Exports/ · Dashboard/ · Settings/
├── Http/Middleware/   ResolveTenant, EnsureAccountActive, EnsureOrganizationUser, EnsurePlatformUser, SupportModeReadOnly
├── Http/Requests/  Http/Resources/
├── Jobs/              Imports/ · Assignments/ · Followups/ · Exports/ · Maintenance/ · Middleware/WithTenantContext
├── Models/            + Concerns/BelongsToOrganization, Scopes/OrganizationScope
├── Queries/           VisibleLeadsQuery, ReviewQueueQuery, Dashboard/*, Reports/*, Platform/*
├── Rules/             TenantExists, TenantUnique, ValidMobile, CustomFieldValue
└── Support/           Tenancy/TenantContext, Phone/PhoneNormalizer, Audit/AuditLogger,
                       Permissions/PermissionCatalogue, CustomFields/CustomFieldValidator
resources/js/  pages/{auth,platform,dashboard,leads,imports,assignments,reviews,followups,teams,users,roles,
               reports,exports,settings}  components/{ui,data-table,leads,timeline,filters,custom-fields}
               layouts/  hooks/  types/  lib/
routes/        web.php · platform.php · organization.php · console.php
tests/         Feature/{Tenancy,Auth,Permissions,Imports,Assignments,Reviews,Followups,CustomFields,Platform}  Unit/
```

---

## 13. ER diagram (revised)

```mermaid
erDiagram
    business_types ||--o{ organizations : classifies
    organizations ||--o{ users : employs
    organizations ||--o{ roles : "scopes (Spatie team key)"
    roles }o--o{ permissions : role_has_permissions
    users }o--o{ roles : model_has_roles
    users ||--o{ support_sessions : "platform user opens"
    organizations ||--o{ support_sessions : "accessed in"
    organizations ||--o{ teams : has
    teams ||--o{ team_members : "membership history"
    users ||--o{ team_members : "manager / telecaller"
    organizations ||--o{ lead_statuses : configures
    organizations ||--o{ lead_sources : configures
    organizations ||--o{ lead_categories : configures
    organizations ||--o{ custom_field_definitions : defines
    organizations ||--o{ leads : owns
    lead_statuses ||--o{ leads : status
    lead_sources ||--o{ leads : source
    lead_categories |o--o{ leads : category
    leads ||--o{ lead_custom_field_values : has
    custom_field_definitions ||--o{ lead_custom_field_values : typed_by
    lead_imports ||--o{ lead_import_rows : contains
    lead_imports |o--o{ leads : created
    users ||--o{ lead_imports : uploads
    leads ||--o{ lead_assignments : "assignment history"
    leads |o--o| lead_assignments : current_assignment_id
    users ||--o{ lead_assignments : "assignee / assigned_by"
    teams |o--o{ lead_assignments : "team snapshot"
    lead_assignment_batches |o--o{ lead_assignments : groups
    lead_assignments |o--o| lead_assignments : previous_assignment_id
    lead_assignments ||--o| lead_reviews : "ending creates review"
    lead_reviews |o--o| lead_assignments : "reassign creates new"
    teams |o--o{ lead_reviews : "review queue owner"
    leads ||--o{ lead_calls : has
    leads ||--o{ lead_notes : has
    lead_notes |o--o{ lead_notes : corrects
    leads ||--o{ lead_followups : has
    lead_followups ||--o{ lead_followup_transfers : "transfer audit"
    leads ||--o{ lead_correction_requests : has
    leads ||--o{ lead_activities : timeline
    organizations ||--o{ data_exports : logs
    organizations ||--o{ audit_logs : scopes
```

---

## 14. Open schema-level questions

> **Resolution (2026-12-10):** the product owner approved revision 2 without separate answers, so the **Recommendation** column is adopted as the decision for OPEN-2 … OPEN-12. OPEN-1 and OPEN-13 … OPEN-16 remain open (not blocking Phase 1).

| # | Question | Recommendation |
|---|---|---|
| OPEN-1 | Hosting provider and plan, to verify the §10.1 checklist | Share the provider/plan (or a phpinfo + plan sheet). It's needed before Phase 12, and the cron/`proc_open` answers affect Phase 6–7 details. |
| OPEN-2 | Platform users in the same `users` table (`platform_role`, Gates) or a separate `platform_admins` table with its own guard and login? | **Same table + Gates.** One login (with 2FA and passkeys reused), and the CHECK constraint keeps the two kinds of user apart. |
| OPEN-3 | Does a manager allocation expire? What happens to a manager's allocated leads when the manager is deactivated or removed from a team? | No expiry. On deactivation, allocated leads return to the pool, with activity entries. |
| OPEN-4 | Can a telecaller with **no** active team receive leads? | No. Telecallers must be in a team, so every expiry has a reviewing manager. |
| OPEN-5 | A telecaller moves to another team while holding active leads | Assignments keep their old team snapshot and stay supervised by the old team until they end. The admin sees a warning and can bulk-revoke. |
| OPEN-6 | A manager whose team handled a lead in the past: full history, or only their team's part? | Only their team's part plus the history before it. Managers of the current team see everything. |
| OPEN-7 | Revoke without choosing a new telecaller: where does the lead go? | Review queue by default; the person revoking may pick hold or pool. |
| OPEN-8 | On Converted/Lost: (a) pending follow-ups? (b) can a closed lead be reopened, by whom, into which state? (c) can the telecaller still view a lead they converted? | (a) Auto-cancel with reason `lead_closed`. (b) Client Admin / authorized manager can reopen, into `on_hold` under the reopener. (c) No lead access; their reports still count it. |
| OPEN-9 | Default status list: the new list drops *Not Contacted* and *Not Interested* from the original brief. Confirm? Should scheduling a follow-up auto-set status *Follow-up*? | Seed the confirmed 6 and let organizations add their own. No automatic status change. |
| OPEN-10 | One category per lead or many? | One. |
| OPEN-11 | Required custom fields on import: reject rows missing them, or import and flag? | Reject only if the column is mapped; leads remain editable. |
| OPEN-12 | Can a user belong to more than one organization? | No (globally unique email). |
| OPEN-13 | Duplicate on import whose existing lead is Closed (Lost) or soft-deleted: just skip, or skip **and** flag "possible re-enquiry" in the report? | Skip and flag it in the report with the existing lead's status. |
| OPEN-14 | Support mode: mask mobile numbers? Notify the Client Admin? Maximum session length? | Mask, show the session in the organization audit log, 60 minutes. |
| OPEN-15 | Default retention period for terminated organizations; offer a final data export before purge? | 90 days, with an export offered at termination. |
| OPEN-16 | Expected scale (organizations, users per organization, leads per organization, largest import file) | Needed before the Phase 4 benchmark and Phase 9 report design. |
