<?php

use App\Http\Controllers\DeployController;
use Illuminate\Support\Facades\Route;

/*
| Deployment console. Loaded outside the "web" group (see bootstrap/app.php): no session, no
| database, no Inertia, so it works on a fresh server before the first migration and during
| maintenance mode. Every route 404s unless CRM_DEPLOY_KEY is configured.
*/
Route::prefix('deploy')->name('deploy.')->controller(DeployController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('unlock', 'unlock')->name('unlock');
    Route::post('lock', 'lock')->name('lock');
    Route::post('run/{action}', 'run')->where('action', '[a-z-]+')->name('run');
});
