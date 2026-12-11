<?php

use App\Http\Controllers\Organization\AuditLogController;
use App\Http\Controllers\Organization\CustomFieldController;
use App\Http\Controllers\Organization\ImportController;
use App\Http\Controllers\Organization\LeadSettingsController;
use App\Http\Controllers\Organization\OrganizationSettingsController;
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

Route::middleware(['auth', 'organization'])->group(function () {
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

    Route::get('audit-log', [AuditLogController::class, 'index'])->middleware('permission:audit.view')->name('audit-log.index');
});
