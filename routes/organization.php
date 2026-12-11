<?php

use App\Http\Controllers\Auth\ImpersonationController;
use App\Http\Controllers\Organization\AssignmentController;
use App\Http\Controllers\Organization\AuditLogController;
use App\Http\Controllers\Organization\CommunicationController;
use App\Http\Controllers\Organization\CorrectionController;
use App\Http\Controllers\Organization\CustomFieldController;
use App\Http\Controllers\Organization\ExportController;
use App\Http\Controllers\Organization\FollowupController;
use App\Http\Controllers\Organization\ImportController;
use App\Http\Controllers\Organization\LeadController;
use App\Http\Controllers\Organization\LeadSettingsController;
use App\Http\Controllers\Organization\OrganizationSettingsController;
use App\Http\Controllers\Organization\ReportController;
use App\Http\Controllers\Organization\ReviewController;
use App\Http\Controllers\Organization\RoleController;
use App\Http\Controllers\Organization\TeamController;
use App\Http\Controllers\Organization\TeamMemberController;
use App\Http\Controllers\Organization\UserController;
use App\Models\Role;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Route;

/*
| Organization area. Every route here needs:
|   auth          a signed-in user (EnsureAccountActive + ResolveTenant run for all web routes),
|   organization  organization staff whose tenant context is their own organization,
|   permission:…  the Spatie permission for the screen ("a|b" = either),
| and Actions re-check record-level rules (privilege guards, locked roles, …).
*/

// Role has no tenant scope (see App\Models\Role), so {role} is resolved with an explicit
// organization filter: another organization's role id is a 404.
Route::bind('role', fn (string $value) => Role::query()
    ->forOrganization((int) app(TenantContext::class)->id())
    ->whereKey((int) $value)
    ->firstOrFail());

Route::middleware(['auth', 'verified', 'organization'])->group(function () {
    Route::controller(OrganizationSettingsController::class)->middleware('permission:organization.settings.manage')->group(function () {
        Route::get('organization/settings', 'edit')->name('organization.settings.edit');
        Route::put('organization/settings', 'update')->name('organization.settings.update');
    });

    Route::controller(UserController::class)->prefix('users')->name('users.')->group(function () {
        Route::get('/', 'index')->middleware('permission:users.view|users.manage')->name('index');

        Route::middleware('permission:users.manage')->group(function () {
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('{user}/edit', 'edit')->name('edit');
            Route::put('{user}', 'update')->name('update');
            Route::post('{user}/deactivate', 'deactivate')->name('deactivate');
            Route::post('{user}/reactivate', 'reactivate')->name('reactivate');
            Route::put('{user}/password', 'password')->name('password');
        });
    });

    // "Log in as" (Client Admins only; the rules live in App\Support\Auth\Impersonation).
    Route::post('users/{user}/impersonate', [ImpersonationController::class, 'store'])
        ->middleware(['permission:users.manage', 'throttle:20,1'])->name('users.impersonate');

    Route::resource('roles', RoleController::class)->except('show')->middleware('permission:roles.manage');

    Route::controller(TeamController::class)->prefix('teams')->name('teams.')->group(function () {
        Route::middleware('permission:teams.manage')->group(function () {
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('{team}/edit', 'edit')->name('edit');
            Route::put('{team}', 'update')->name('update');
        });

        Route::middleware('permission:teams.view|teams.manage')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('{team}', 'show')->name('show');
        });
    });

    Route::controller(TeamMemberController::class)->middleware('permission:teams.manage')->group(function () {
        Route::post('teams/{team}/members', 'store')->name('teams.members.store');
        Route::delete('teams/{team}/members/{member}', 'destroy')->name('teams.members.destroy');
    });

    Route::controller(LeadSettingsController::class)->prefix('lead-settings')->name('lead-settings.')
        ->middleware('permission:lead_config.manage')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('statuses', 'storeStatus')->name('statuses.store');
            Route::put('statuses/{status}', 'updateStatus')->name('statuses.update');
            Route::post('sources', 'storeSource')->name('sources.store');
            Route::put('sources/{source}', 'updateSource')->name('sources.update');
            Route::post('categories', 'storeCategory')->name('categories.store');
            Route::put('categories/{category}', 'updateCategory')->name('categories.update');
        });

    Route::controller(CustomFieldController::class)->prefix('custom-fields')->name('custom-fields.')
        ->middleware('permission:custom_fields.manage')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('{field}/edit', 'edit')->name('edit');
            Route::put('{field}', 'update')->name('update');
            Route::post('{field}/archive', 'archive')->name('archive');
            Route::post('{field}/restore', 'restore')->name('restore');
        });

    Route::controller(LeadController::class)->prefix('leads')->name('leads.')->group(function () {
        Route::get('/', 'index')->middleware('can:viewAny,App\Models\Lead')->name('index');
        Route::get('create', 'create')->middleware('can:create,App\Models\Lead')->name('create');
        Route::post('/', 'store')->middleware('can:create,App\Models\Lead')->name('store');
        // Record access (404 for leads the user cannot see) is checked in the controller.
        Route::get('{lead}', 'show')->whereNumber('lead')->name('show');
        Route::get('{lead}/edit', 'edit')->whereNumber('lead')->name('edit');
        Route::put('{lead}', 'update')->whereNumber('lead')->name('update');
        Route::delete('{lead}', 'destroy')->whereNumber('lead')->name('destroy');
    });

    // Handing out leads. AssignmentAuthority decides per action; lead access (404) in the controller.
    Route::controller(AssignmentController::class)->middleware('permission:assignments.manage.all|assignments.manage.team')->group(function () {
        Route::get('assignments', 'index')->name('assignments.index');
        Route::post('assignments', 'store')->middleware('throttle:30,1')->name('assignments.store');
        Route::post('assignments/revoke', 'revokeMany')->middleware('throttle:30,1')->name('assignments.revoke');
        Route::post('leads/{lead}/assignment/extend', 'extend')->whereNumber('lead')->name('leads.assignment.extend');
        Route::post('leads/{lead}/assignment/revoke', 'revoke')->whereNumber('lead')->name('leads.assignment.revoke');
        Route::post('leads/{lead}/assignment/reassign', 'reassign')->whereNumber('lead')->name('leads.assignment.reassign');
        Route::post('leads/{lead}/allocation/return', 'returnAllocation')->whereNumber('lead')->name('leads.allocation.return');
    });

    // Review queue (expired / revoked / deactivated / reopened). Team scoping in AssignmentAuthority.
    Route::controller(ReviewController::class)->middleware('permission:reviews.manage.all|reviews.manage.team')->group(function () {
        Route::get('reviews', 'index')->name('reviews.index');
        Route::post('reviews/decide', 'decide')->middleware('throttle:30,1')->name('reviews.decide');
        Route::post('leads/{lead}/reopen', 'reopen')->whereNumber('lead')->name('leads.reopen');
    });

    // Calls, notes and follow-ups (§5.12). Access: LeadPolicy::logCommunication, in the form requests.
    Route::middleware('throttle:120,1')->group(function () {
        Route::post('leads/{lead}/calls', [CommunicationController::class, 'storeCall'])->whereNumber('lead')->name('leads.calls.store');
        Route::post('leads/{lead}/notes', [CommunicationController::class, 'storeNote'])->whereNumber('lead')->name('leads.notes.store');
        Route::post('leads/{lead}/followups', [FollowupController::class, 'store'])->whereNumber('lead')->name('leads.followups.store');
        Route::post('followups/{followup}/complete', [FollowupController::class, 'complete'])->whereNumber('followup')->name('followups.complete');
        Route::post('followups/{followup}/cancel', [FollowupController::class, 'cancel'])->whereNumber('followup')->name('followups.cancel');
        Route::post('followups/{followup}/reschedule', [FollowupController::class, 'reschedule'])->whereNumber('followup')->name('followups.reschedule');
    });
    Route::get('followups', [FollowupController::class, 'index'])->name('followups.index');

    Route::post('leads/{lead}/corrections', [CorrectionController::class, 'store'])->whereNumber('lead')->name('leads.corrections.store');
    Route::controller(CorrectionController::class)->prefix('corrections')->name('corrections.')->middleware('permission:corrections.review')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('{correction}/review', 'review')->name('review');
    });

    Route::controller(ImportController::class)->prefix('imports')->name('imports.')->group(function () {
        Route::get('/', 'index')->middleware('permission:imports.view|imports.create')->name('index');
        Route::middleware('permission:imports.create')->group(function () {
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
            Route::put('{import}/mapping', 'mapping')->name('mapping');
            Route::post('{import}/remap', 'remap')->name('remap');
            Route::post('{import}/confirm', 'confirm')->name('confirm');
            Route::post('{import}/cancel', 'cancel')->name('cancel');
            Route::get('{import}/problems.csv', 'errorReport')->name('error-report');
        });
        Route::get('{import}', 'show')->middleware('permission:imports.view|imports.create')->whereNumber('import')->name('show');
    });

    // Reports (§5.13). Whose numbers: ReportAccess. The CSV is an export: ExportAccess, logged.
    Route::controller(ReportController::class)->middleware('permission:reports.organization|reports.team|reports.own')->group(function () {
        Route::get('reports', 'index')->name('reports.index');
        Route::get('reports/performance.csv', 'export')->middleware('throttle:20,1')->name('reports.export');
    });

    // Logged exports (decision M). Scope from ExportAccess; downloads only by the requester.
    Route::controller(ExportController::class)->middleware('permission:exports.organization|exports.team')->group(function () {
        Route::get('exports', 'index')->name('exports.index');
        Route::post('exports', 'store')->middleware('throttle:10,1')->name('exports.store');
        Route::get('exports/{export}/download', 'download')->whereNumber('export')->name('exports.download');
    });
    Route::get('audit-log', [AuditLogController::class, 'index'])->middleware('permission:audit.view')->name('audit-log.index');
});
