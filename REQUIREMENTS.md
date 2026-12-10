# Project: Codex CRM Solutions – Multi-Tenant Sales CRM

> **How to read this document**
> - Part 1 (below) is the original project brief.
> - **Part 2 – Confirmed Business Decisions** (at the end) records decisions confirmed by the product owner on 2026-12-10.
> - **Where Part 2 conflicts with Part 1, Part 2 wins** (e.g. Laravel 13 instead of Laravel 12; the revised lead status list).
> - Technical design lives in `PROJECT_ARCHITECTURE.md`; status lives in `PROJECT_PROGRESS.md`.

---

# Part 1 – Original Project Brief

Act as a Senior Laravel Architect, Full-Stack Developer, Database Designer, and UI/UX Engineer.

Your responsibility is to design and develop a production-ready, scalable, secure, multi-tenant Sales CRM system for Codex CRM Solutions.

This CRM will be used by multiple businesses, including matrimonial platforms, e-commerce companies, and other organizations that manage sales leads and telecalling teams.

You must develop this project in a structured manner, phase by phase and module by module.

**IMPORTANT: Do not attempt to build the entire application in one go. First understand the requirements, establish the architecture, prepare the implementation plan, and then execute each phase separately.**

---

# 1. Technology Stack

Use the following technology stack:

- Backend: Laravel 12
- PHP: PHP 8.2+
- Frontend: React 19
- Integration: Inertia.js
- Language: TypeScript
- Styling: Tailwind CSS v4
- Database: MySQL
- Build Tool: Vite
- Authentication: Laravel authentication
- Authorization: Role-based permissions
- Permissions Package: Spatie Laravel Permission
- Excel/CSV Import: Maatwebsite Laravel Excel
- Background Processing: Laravel Queues
- Scheduled Tasks: Laravel Scheduler
- Notifications: Laravel Notifications

Use Laravel's built-in features wherever appropriate instead of unnecessarily creating custom solutions.

Before installing any package, check compatibility with Laravel 12.

# 2. Project Overview

Codex CRM Solutions is the platform owner.

The application is a multi-tenant CRM. Multiple organizations will use the same application, but their data must remain isolated.

Example organizations:

1. Matrimony Platform A
2. Matrimony Platform B
3. E-commerce Company
4. Other Business Organizations

Each organization manages its own leads, employees, telecallers, sales managers, assignments, and reports.

The Codex platform administrator has platform-level management capabilities.

# 3. User Roles and Permissions

Implement the following user hierarchy.

## A. Platform Super Admin – Codex CRM Solutions

Responsibilities:

- Manage the entire CRM platform.
- Create, edit, activate, and deactivate client organizations.
- Manage organization-level administrators.
- View platform-wide statistics.
- Manage subscription or account status if required.
- Monitor platform activity.
- Access organization data only through authorized platform-level permissions.
- Maintain platform-wide audit logs.

## B. Client Admin

Each organization has its own administrator.

Responsibilities:

- Manage organization information.
- Create and manage sales managers and telecallers.
- Upload Excel and CSV files.
- View all organization leads.
- Assign leads to telecallers.
- Configure lead assignment duration.
- View expired leads.
- View reports and team performance.
- Manage lead categories and settings.

## C. Sales Manager

Responsibilities:

- View assigned team members.
- Monitor telecaller performance.
- View team leads.
- Review expired assignments.
- Approve lead reassignment.
- Select another telecaller for reassignment.
- View complete communication history.
- Monitor pending follow-ups.
- Review lead conversion reports.

## D. Telecaller / Sales Executive

Responsibilities:

- View currently assigned leads.
- View customer information.
- Call customers.
- Update lead temperature.
- Update lead status.
- Add notes.
- Record call details.
- Schedule follow-ups.
- View previous communication history for leads currently assigned to them.
- View assignment expiry dates.
- Receive notifications about new assignments and upcoming follow-ups.

Important access rule:

A telecaller must only access leads that are currently assigned to them through an active assignment.

Once an assignment expires, the previous telecaller must immediately lose access to that lead and its associated notes, calls, and follow-ups.

Do not rely on frontend restrictions alone. Enforce access using Laravel policies, middleware where appropriate, and organization-scoped queries.

# 4. Multi-Tenant Architecture

Implement a shared-database, shared-application multi-tenant architecture.

Use an `organization_id` column for organization-specific records.

Every organization must have isolated data.

Requirements:

- Organization A must never access Organization B's leads.
- Organization A must never access Organization B's employees.
- Users must belong to an organization, except platform-level administrators where applicable.
- Validate organization ownership in every relevant service and API request.
- Apply proper database relationships and query scopes.
- Avoid trusting organization IDs supplied directly by the frontend.
- Ensure tenant isolation in background jobs, reports, exports, and notifications.

Prefer centralized tenant resolution and reusable organization-scoping logic.

# 5. Main Application Modules

Develop the application using these modules.

## Module 1: Authentication and Authorization

Features:

- Login and logout.
- Password reset.
- User management.
- Role management.
- Permission management.
- Organization-aware authentication.
- Protected routes.
- Middleware and Laravel Policies.

Implement role-based access control using Spatie Laravel Permission where appropriate.

## Module 2: Organization Management

Platform Super Admin can:

- Create organizations.
- Edit organizations.
- Activate or deactivate organizations.
- Create organization administrators.
- View organization details.
- View organization statistics.

Organization fields:

- Organization name.
- Organization code.
- Business type.
- Email.
- Phone.
- Address.
- Status.
- Created date.

Business types should be configurable, with examples such as Matrimony, E-commerce, and Other.

## Module 3: User and Team Management

Client Admin can:

- Create users.
- Edit user details.
- Activate/deactivate users.
- Assign roles.
- Create teams.
- Add users to teams.
- Assign managers to teams.
- View team members.

Sales Managers can view and manage only their authorized teams.

## Module 4: Bulk Lead Import

This is a critical module.

Allow Client Admins to upload:

- Excel `.xlsx`
- Excel `.xls`
- CSV `.csv`

Expected input columns:

- Name
- Mobile Number
- Email
- Location

Import workflow:

1. Upload file.
2. Read and validate headers.
3. Allow column mapping.
4. Preview records.
5. Validate individual records.
6. Detect duplicates.
7. Show valid and invalid records.
8. Confirm import.
9. Process large files using Laravel Queues.
10. Generate import summary and error report.

Display:

- Total uploaded records.
- Successfully imported records.
- Duplicate records.
- Invalid records.
- Failed records.

Important rules:

- Duplicate detection must be organization-specific.
- Normalize mobile numbers before comparison.
- Do not block the entire import because of a few invalid records.
- Use batch processing.
- Maintain import history.
- Allow downloading failed-record reports.
- Avoid processing thousands of records in a single HTTP request.

Create appropriate jobs and events for import processing.

## Module 5: Lead Management

Create a complete lead management module.

Lead fields:

- Name
- Mobile
- Email
- Location
- Organization
- Lead temperature
- Lead status
- Source/import reference
- Current assignment
- Created date
- Updated date

Lead temperature categories:

- Hot
- Warm
- Cold
- Junk

Lead lifecycle statuses:

- New
- Not Contacted
- Contacted
- Follow-up
- Interested
- Not Interested
- Converted
- Lost

Important:

Lead temperature and lead status are separate concepts.

Provide:

- Lead listing.
- Lead details.
- Search.
- Filters.
- Sorting.
- Pagination.
- Bulk selection.
- Lead activity timeline.

## Module 6: Lead Assignment Management

This is the core business module.

Client Admin and authorized Sales Managers can assign leads.

Assignment options:

- Select individual leads.
- Select multiple leads.
- Assign a specified quantity of available leads.
- Select telecaller.
- Select assignment duration.
- Manually assign leads.
- Automatically distribute leads using round-robin.

Dynamic expiry:

The administrator must be able to assign leads for any number of days.

Examples:

- 1 day.
- 3 days.
- 5 days.
- 7 days.
- 15 days.
- 30 days.

Do not hardcode assignment duration.

Store:

- Lead ID.
- Assigned user.
- Assigned by.
- Assignment date.
- Expiry date.
- Previous assignment ID.
- Assignment status.

Use timestamps and consistent timezone handling.

Prevent a lead from having multiple active assignments unless a future, explicitly approved shared-assignment feature is implemented.

Use database transactions and row locking to prevent duplicate assignments during concurrent operations.

## Module 7: Assignment Expiry and Manager Approval

When an assignment expires:

1. Automatically detect the expired assignment.
2. Change its status to `expired_pending_review`.
3. Revoke the previous telecaller's access immediately.
4. Add the lead to the manager's expired-lead review queue.
5. Notify the manager.
6. Do not automatically return the lead to the general assignment pool.
7. Wait for manager approval.

The Sales Manager must be able to:

- Review expired leads.
- View previous telecaller details.
- View customer communication history.
- Review notes and call history.
- Check pending follow-ups.
- Select a new telecaller.
- Approve reassignment.
- Record a reassignment reason.

If no reassignment is approved, the lead remains under manager control.

## Module 8: Lead Reassignment and Communication History Transfer

This module is extremely important.

Example:

Telecaller Rahul receives a lead for three days.

Rahul:

- Calls the customer.
- Adds notes.
- Records customer requirements.
- Schedules a follow-up.

The assignment expires.

The manager assigns the same lead to Amit.

Amit must receive:

- Complete customer details.
- All previous call records.
- All previous notes.
- Complete activity timeline.
- Lead temperature and status.
- All pending follow-ups.
- Original follow-up dates and times.

Important business rules:

1. Lead communication history belongs to the lead, not the telecaller.
2. Never delete previous communication.
3. Never duplicate communication records during reassignment.
4. Preserve the original creator of notes and calls.
5. Previous telecaller loses access after expiry.
6. New telecaller receives authorized access after reassignment.
7. Manager retains access to the complete history.
8. Keep a complete reassignment audit trail.

Use a permanent lead activity history with assignment-aware authorization.

## Module 9: Follow-up Management

Follow-ups are a critical part of sales operations.

Fields:

- Lead ID.
- Assignment ID.
- Created by.
- Assigned to.
- Follow-up date/time.
- Notes.
- Status.
- Completion timestamp.

Follow-up statuses:

- Pending
- Completed
- Cancelled
- Overdue

Important reassignment rule:

When a lead is reassigned, all pending follow-ups must automatically transfer to the new telecaller.

During transfer:

- Change the responsible telecaller.
- Update the assignment reference.
- Preserve the original scheduled date/time.
- Preserve the original notes.
- Preserve the original creator.
- Record who transferred the follow-up and when.

Completed follow-ups must remain in historical records and must not be transferred as pending tasks.

Create a `lead_followup_transfers` table for transfer auditing.

Do not cancel existing pending follow-ups merely because the previous assignment expired.

## Module 10: Calling and Activity Management

Allow telecallers to record:

- Call date/time.
- Call duration.
- Call outcome.
- Call notes.
- Customer response.
- Next follow-up.

Call outcomes can include:

- Answered.
- Not Answered.
- Busy.
- Switched Off.
- Invalid Number.
- Interested.
- Not Interested.

Provide a chronological activity timeline for every lead.

Keep calling records separate from general notes and follow-ups.

## Module 11: Dashboards

Create separate dashboards for each role.

### Platform Super Admin Dashboard

- Total organizations.
- Active organizations.
- Total users.
- Total leads across platform.
- Total imports.
- Platform activity.

### Client Admin Dashboard

- Total leads.
- Available leads.
- Assigned leads.
- Expired leads pending review.
- Converted leads.
- Team performance.
- Import statistics.

### Sales Manager Dashboard

- Total team leads.
- Leads assigned to team.
- Expiring leads.
- Expired leads awaiting approval.
- Pending follow-ups.
- Telecaller performance.
- Conversion statistics.

### Telecaller Dashboard

- Total assigned leads.
- New leads.
- Contacted leads.
- Hot leads.
- Warm leads.
- Cold leads.
- Junk leads.
- Today's follow-ups.
- Overdue follow-ups.
- Expiring assignments.

## Module 12: Reports and Analytics

Provide:

- Lead import reports.
- Lead assignment reports.
- Lead expiry reports.
- Reassignment reports.
- Telecaller performance.
- Manager performance.
- Conversion reports.
- Hot/Warm/Cold/Junk distribution.
- Follow-up completion reports.

Every report must respect organization and role permissions.

## Module 13: Notifications

Use Laravel Notifications.

Notify users when:

- New leads are assigned.
- Assignments are expiring soon.
- Assignments expire.
- Leads are awaiting manager review.
- Leads are reassigned.
- Follow-ups are approaching.
- Follow-ups become overdue.

Use database notifications initially. Keep the design extensible for email and other notification channels.

## Module 14: Activity Logs and Audit Trail

Record important actions:

- Lead imported.
- Lead assigned.
- Assignment expired.
- Assignment reassigned.
- Lead status updated.
- Lead temperature changed.
- Note created.
- Follow-up transferred.
- User created or deactivated.

Track:

- User ID.
- Organization ID.
- Action.
- Related record.
- Previous values where appropriate.
- New values where appropriate.
- Timestamp.

Never silently overwrite important business history.

---

# 6. Database Design Requirements

Design a normalized MySQL schema.

Start with these tables and add others if required:

1. organizations
2. users
3. roles
4. permissions
5. teams
6. team_members
7. leads
8. lead_imports
9. lead_import_errors
10. lead_assignments
11. lead_calls
12. lead_notes
13. lead_followups
14. lead_followup_transfers
15. lead_activities
16. lead_reassignment_requests

Define:

- Primary keys.
- Foreign keys.
- Indexes.
- Unique constraints.
- Database relationships.
- Delete behavior.
- Enum or status handling.

Avoid unnecessary duplication.

Use appropriate database constraints and transactions.

Important design requirement:

One lead can have many historical assignments, calls, notes, follow-ups and activities, but only one active assignment at a time in the initial system.

Before creating migrations, prepare an ER diagram and explain every table and relationship.

---

# 7. Architecture and Code Quality

Use a clean Laravel architecture.

Suggested organization:

app/
  Models/
  Enums/
  Services/
  Actions/
  Jobs/
  Events/
  Listeners/
  Notifications/
  Policies/
  Http/
    Controllers/
    Requests/

Keep controllers thin.

Business logic should live in dedicated service classes or actions.

Use:

- Form Request validation.
- Eloquent relationships.
- Policies and Gates.
- Database transactions.
- Queued jobs.
- Events and listeners where useful.
- PHP enums for stable status values.
- API/resource transformation where needed.
- Proper exception handling.

Do not put all business logic inside controllers.

Do not create unnecessary abstractions or over-engineer simple operations.

---

# 8. Frontend and UI/UX Requirements

Build a modern, professional B2B SaaS CRM interface.

Design principles:

- Clean and modern dashboard.
- Consistent spacing.
- Professional typography.
- Responsive layout.
- Sidebar navigation.
- Top navigation.
- Reusable components.
- Data tables with filters.
- Search and pagination.
- Confirmation dialogs.
- Toast notifications.
- Loading states.
- Empty states.
- Error states.
- Form validation.

Use React 19, TypeScript, Inertia.js and Tailwind CSS v4.

Create separate navigation and dashboard experiences based on user roles.

Avoid unnecessary animations and excessive colors.

The application should feel like a professional commercial CRM, not a basic admin panel.

Do not introduce unrelated features that are not required by the business.

---

# 9. Development Phases

You MUST follow this sequence.

## Phase 0 – Existing Project Inspection and Planning

Before writing code:

1. Inspect the existing project.
2. Read composer.json and package.json.
3. Inspect Laravel and PHP versions.
4. Understand existing authentication.
5. Inspect database configuration.
6. Review existing frontend structure.
7. Identify reusable existing components.
8. Identify missing dependencies.

Do not overwrite existing working code without understanding it.

Deliver:

- Existing project assessment.
- Proposed architecture.
- Development roadmap.
- Required packages.
- Identified risks.

Stop and report findings before starting implementation.

## Phase 1 – Foundation and Database Architecture

Tasks:

- Prepare ER diagram.
- Finalize table structures.
- Define relationships.
- Create migrations.
- Create models.
- Configure model relationships.
- Create enums.
- Add essential indexes.
- Implement organization-level data isolation.

Deliver working migrations and database documentation.

Verify with migration and relationship tests.

## Phase 2 – Authentication and Permissions

Implement:

- Login.
- Logout.
- Password reset.
- Roles.
- Permissions.
- Organization-aware access.
- Middleware.
- Policies.

Test every role.

## Phase 3 – Organization and User Management

Implement:

- Organization CRUD.
- User CRUD.
- Team management.
- Team membership.
- Manager assignment.
- Role management.

## Phase 4 – Bulk Import

Implement:

- Excel and CSV upload.
- Column mapping.
- Preview.
- Validation.
- Duplicate detection.
- Queue processing.
- Import progress.
- Import reports.

Test with small and large datasets.

## Phase 5 – Lead Management

Implement:

- Lead CRUD.
- Search.
- Filters.
- Pagination.
- Temperature.
- Status.
- Lead details.
- Activity timeline.

## Phase 6 – Assignment Engine

Implement:

- Manual assignment.
- Bulk assignment.
- Quantity-based assignment.
- Dynamic expiry.
- Round-robin assignment.
- Assignment history.
- Concurrency protection.

## Phase 7 – Expiry and Reassignment

Implement:

- Scheduled expiry checks.
- Manager review queue.
- Reassignment approval.
- New telecaller assignment.
- Previous telecaller access revocation.
- Reassignment history.

## Phase 8 – Communication and Follow-ups

Implement:

- Calling history.
- Notes.
- Follow-up scheduling.
- Follow-up transfer.
- Activity history.
- Access control.

## Phase 9 – Dashboards and Reports

Build role-specific dashboards and reporting.

## Phase 10 – Notifications and Audit Logs

Implement notification workflows and audit history.

## Phase 11 – Testing and Optimization

Test:

- Authentication.
- Tenant isolation.
- Permissions.
- Bulk imports.
- Duplicate prevention.
- Assignment expiry.
- Concurrent assignments.
- Reassignment.
- Follow-up transfer.
- Unauthorized access.
- Performance with large datasets.

Use automated Laravel feature and unit tests.

## Phase 12 – Final Review and Deployment Preparation

Review:

- Security.
- Database indexes.
- Queue configuration.
- Scheduler configuration.
- Environment variables.
- Error handling.
- Production build.
- Deployment instructions.

---

# 10. Strict Working Instructions

Follow these rules throughout development.

1. Never implement all phases at once.
2. Never skip architecture planning.
3. Work on one phase and its modules at a time.
4. Before starting each phase, explain what you will implement.
5. After implementation, summarize the files created or modified.
6. Explain important architectural decisions.
7. Run relevant migrations and tests.
8. Fix errors before moving forward.
9. Do not break previously completed modules.
10. Keep documentation updated.
11. Use existing Laravel features wherever possible.
12. Never hardcode organization IDs, user IDs, assignment durations or other business-specific values.
13. Use transactions for critical business operations.
14. Enforce permissions on the backend.
15. Do not mark a feature complete without verifying it.
16. If a requirement is ambiguous, ask before making a major architectural decision.
17. Do not generate fake data in production.
18. Keep all modules maintainable and reusable.
19. Do not change the technology stack without approval.
20. Maintain a clear record of completed, pending and blocked tasks.

Create a `PROJECT_PROGRESS.md` file to track:

- Current phase.
- Current module.
- Completed tasks.
- Pending tasks.
- Known issues.
- Tests performed.
- Next steps.

Also maintain a `PROJECT_ARCHITECTURE.md` file documenting the system architecture and important business rules.

---

# 11. Initial Task – Start Here

Do not start coding immediately.

Your first task is:

1. Inspect the existing project.
2. Understand its current architecture.
3. Review all existing dependencies.
4. Prepare the complete system architecture.
5. Prepare the database ER diagram.
6. Explain all database tables and relationships.
7. Explain the lead assignment and expiry workflow.
8. Explain the manager approval and reassignment workflow.
9. Explain how communication history and pending follow-ups transfer.
10. Prepare the phase-wise implementation checklist.

Present your findings and wait for my approval before implementing Phase 1.

**Final objective:** Build a secure, maintainable, scalable, multi-tenant Sales CRM for Codex CRM Solutions that can support multiple client organizations and their complete lead management and telecalling operations.
---

# Part 2 – Confirmed Business Decisions (2026-12-10)

These decisions override Part 1 wherever they conflict.

## A. Framework and PHP versions
- Laravel 13 on PHP 8.4, with compatible, stable versions of all dependencies.
- Do not downgrade to Laravel 12 unless a critical package compatibility issue makes Laravel 13 unsuitable; explain the issue before changing versions.

## B. Database
- MySQL 8.4 LTS. MariaDB 10.4 must not be used as the development database.
- Local development uses the same database engine as production (Docker or native MySQL).
- InnoDB, proper foreign keys, indexes and transactions.

## C. Hosting
- Production: **Linux-based shared hosting**. The application must work within shared-hosting limitations.
- Laravel 13 / PHP 8.4 and MySQL 8.4 provided the plan supports them; otherwise verify the provider's versions and compatibility.
- Database queues initially (no Redis requirement).
- No dependency on permanently running queue workers or Supervisor; use scheduled Cron jobs where supported.
- Bulk imports use chunking and batch processing; avoid long-running HTTP requests.
- Assignment expiry processing must work with scheduled Cron execution.
- Do not assume SSH, Composer, Node.js or background processes are available — verify first.
- If hosting cannot support a required feature, explain and propose a compatible alternative before implementation.
- Keep the architecture portable to VPS/cloud later without major code changes.
- Document hosting limitations and workarounds.

## D. Teams and lead pools
- A telecaller belongs to exactly one active sales team at a time.
- A team can have multiple managers; a manager can manage multiple teams if authorized.
- Initially one organization-wide pool of unassigned leads per organization.
- Client Admin can assign leads directly to telecallers, or to a Sales Manager.
- A manager who receives leads distributes them among their authorized team members.
- One active lead assignment at a time.
- Team membership changes never delete historical assignment records.
- Only Client Admins upload Excel/CSV files initially; managers distribute but cannot import by default.

## E. Manager visibility
Managers can see: current leads of their teams; leads previously handled by their teams; expired leads awaiting review; complete communication and reassignment history for their authorized teams.
- Historical team and assignment information is preserved when a lead moves between teams.
- Managers do not automatically gain access to another team's records merely because they currently manage a different team.

## F. Duration and conversion
- Assignment duration is configurable in days; 3 days = exactly 72 hours from the assignment timestamp.
- Timestamps stored in UTC; displayed in the organization's timezone.
- When a lead becomes Converted or Lost, its active assignment closes immediately.
- All historical communication and assignment records are preserved.
- Converted and Lost leads never return to the normal pool automatically.

## G. Early assignment actions
- Authorized Client Admins and Sales Managers can extend, revoke, or reassign an active assignment before expiry.
- Every action is recorded in activity history with user, timestamp and reason.
- The same telecaller may receive the same lead again — always as a **new** assignment record (never reactivate or overwrite an old one).

## H. Expired lead review
On expiry the lead moves to the manager's review queue. The manager can:
1. Reassign to another telecaller.
2. Put on hold (unavailable for assignment until reviewed again).
3. Return to the organization's general pool.
- Reason and history recorded for every action.
- When a telecaller is deactivated: revoke their active lead access immediately and move their active assignments into the manager review queue. Never delete their calls, notes or activities.

## I. Duplicate handling
- Mobile number is mandatory for every lead; normalized before duplicate checking.
- Duplicate detection is organization-specific; the normalized mobile number is the unique business key within an organization.
- Duplicates found during import are **skipped** (existing lead details are not updated) and shown in the import report.
- The original lead and its history are preserved.

## J. Phone region
- Default country India (+91); international numbers supported.
- Store normalized numbers in E.164; handle country code and display formatting; validate per country.

## K. Custom fields and lead categories
- Configurable custom fields per organization (definitions + per-lead values); no per-business-type columns.
- Keep separate: **Temperature** (Hot, Warm, Cold, Junk), **Status** (New, Contacted, Follow-up, Interested, Converted, Lost), **Source** (Website, Advertisement, CSV Import, Referral…), **Category** (organization-specific classification). Configurable where appropriate.

## O. Custom roles
- Four default roles: Platform Super Admin, Client Admin, Sales Manager, Telecaller.
- Organizations can create custom roles and assign permissions.
- Spatie Laravel Permission with **teams mode enabled from the beginning**, scoped to the organization.
- Spatie "teams" must not be confused with sales teams.
- Platform-level permissions stay separate from organization-level permissions.

## L. Notes and lead editing (later phase)
- Notes are never silently deleted; immutable notes with corrections preferred.
- Any permitted edit keeps an audit history.
- Telecallers cannot directly edit identity fields (mobile, email); they submit correction requests to a manager/admin.

## M. Data visibility and export (later phase)
- Assigned telecallers see full mobile numbers for their currently assigned leads.
- Telecallers cannot bulk export.
- Client Admins and authorized Managers can export organization/team leads; all exports respect permissions and are logged.

## N. Platform Super Admin access (later phase)
- Default: platform-level aggregate statistics only; no unrestricted access to customer communication.
- Audited, read-only support access mode recording who accessed which organization, when and why.

## P. Subscription management
- MVP: Active and Suspended organization statuses only; no billing.
- Architecture extensible for future plans and usage limits.

## Q. Expected scale
- No hardcoded capacity limits; queues for large imports.
- Expected numbers of organizations, users and leads to be confirmed before finalizing performance architecture; reasonable development test data meanwhile.

## R. Retention, notifications and telephony
- Keep lead history while the organization is active; soft deletion where appropriate.
- Configurable retention and deletion policy for terminated organizations.
- Database + email notifications; polling for updates initially, extensible to real-time later.
- No telephony / click-to-call in MVP; keep extensible.

## S. Documentation
- `REQUIREMENTS.md` – business requirements and confirmed decisions (this file).
- `PROJECT_ARCHITECTURE.md` – technical architecture, database relationships, implementation decisions.
- `PROJECT_PROGRESS.md` – completed phases, pending tasks, issues, next steps.

## Decisions adopted on architecture approval (2026-12-10)
Architecture revision 2 was approved; its recommended answers became decisions:
- **Platform users:** same `users` table with a `platform_role`; platform permissions via Laravel Gates, separate from Spatie organization roles.
- **Manager allocations** do not expire; if the manager is deactivated or removed, their undistributed leads return to the organization pool (logged).
- **Telecallers must belong to an active team** to receive leads.
- **Telecaller changes team** while holding leads: existing assignments keep their original team and remain supervised by it until they end; the admin is warned and may bulk-revoke.
- **Past-team managers** see the lead's history up to the point it left their team plus everything created under their team's assignments; managers of the current team see the full history.
- **Revoke without reassign:** the lead goes to the review queue by default; the person revoking may choose hold or return to pool instead.
- **Converted / Lost:** pending follow-ups are auto-cancelled (reason `lead_closed`); Client Admins / authorized managers can reopen a closed lead, which goes `on_hold` under the reopener; the telecaller loses access (reports still count the result).
- **Default statuses:** New, Contacted, Follow-up, Interested, Converted, Lost (organizations may add their own); scheduling a follow-up does not change status automatically.
- **One category per lead.**
- **Required custom fields on import** are enforced only when the column is mapped.
- **One organization per user** (globally unique email).

## Version exception approved (2026-12-10)
- Windows Smart App Control blocks a newly installed PHP 8.4 on the development PC. The product owner chose to use the already-installed **XAMPP PHP 8.2.12**, and therefore approved **Laravel 12** instead of Laravel 13 (exception under decision A).
- Database stays **MySQL 8.4 LTS** (8.4.9, local port 3307), per decision B. XAMPP MariaDB 10.4 is not used.
- An upgrade to Laravel 13 / PHP 8.4 is planned before Laravel 12 security support ends (~Feb 2027).
