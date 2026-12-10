<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// There is no public landing page: visitors go to the dashboard (or the login screen via the auth middleware).
Route::redirect('/', '/dashboard')->name('home');

// Fortify's "home": organization staff get their dashboard, platform staff are sent to /platform.
Route::get('dashboard', DashboardController::class)->middleware('auth')->name('dashboard');

require __DIR__.'/organization.php';
require __DIR__.'/platform.php';
require __DIR__.'/settings.php';
