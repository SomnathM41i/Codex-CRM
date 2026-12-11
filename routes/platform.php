<?php

use App\Http\Controllers\Platform\OrganizationController;
use App\Http\Controllers\Platform\PlatformDashboardController;
use App\Http\Controllers\Platform\SupportSessionController;
use App\Http\Controllers\Platform\SupportViewController;
use App\Support\Permissions\PlatformAbility;
use Illuminate\Support\Facades\Route;

/*
| Platform area (Codex staff only). Abilities are Laravel Gates on users.platform_role
| (PlatformAbility), never Spatie permissions, and the screens never show customer records.
*/
Route::middleware(['auth', 'platform'])->prefix('platform')->name('platform.')->group(function () {
    Route::get('/', PlatformDashboardController::class)
        ->middleware('can:'.PlatformAbility::VIEW_STATS)
        ->name('dashboard');

    Route::middleware('can:'.PlatformAbility::MANAGE_ORGANIZATIONS)
        ->controller(OrganizationController::class)
        ->prefix('organizations')->name('organizations.')
        ->group(function () {
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('{organization}/edit', 'edit')->name('edit');
            Route::put('{organization}', 'update')->name('update');
            Route::post('{organization}/suspend', 'suspend')->name('suspend');
            Route::post('{organization}/reactivate', 'reactivate')->name('reactivate');
        });

    // Support access (decision N, §9): read-only, time-limited, every page view audited.
    Route::middleware('can:'.PlatformAbility::SUPPORT_ACCESS)->group(function () {
        Route::get('support', [SupportSessionController::class, 'index'])->name('support.index');
        Route::post('support', [SupportSessionController::class, 'store'])->middleware('throttle:10,1')->name('support.store');
        Route::post('support/{supportSession}/end', [SupportSessionController::class, 'end'])->whereNumber('supportSession')->name('support.end');

        Route::middleware('support')->prefix('support/{supportSession}')->whereNumber('supportSession')->name('support.')
            ->controller(SupportViewController::class)->group(function () {
                Route::get('/', 'overview')->name('overview');
                Route::get('users', 'users')->name('users');
                Route::get('activity', 'activity')->name('activity');
                Route::get('lead', 'lead')->name('lead');
            });
    });
});
