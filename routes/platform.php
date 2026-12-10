<?php

use App\Http\Controllers\Platform\PlatformDashboardController;
use App\Support\Permissions\PlatformAbility;
use Illuminate\Support\Facades\Route;

/*
| Platform area (Codex staff only). Abilities are Laravel Gates on users.platform_role
| (PlatformAbility), never Spatie permissions, and the screens show aggregates only.
*/
Route::middleware(['auth', 'platform'])->prefix('platform')->name('platform.')->group(function () {
    Route::get('/', PlatformDashboardController::class)
        ->middleware('can:'.PlatformAbility::VIEW_STATS)
        ->name('dashboard');
});
