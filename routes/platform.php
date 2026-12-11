<?php

use App\Http\Controllers\Platform\OrganizationController;
use App\Http\Controllers\Platform\PlatformDashboardController;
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
});
