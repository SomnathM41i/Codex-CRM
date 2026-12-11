<?php

use App\Http\Controllers\Auth\ImpersonationController;
use App\Http\Controllers\Auth\OrganizationRegistrationController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// Public landing page for visitors; signed-in users go straight to their dashboard.
Route::get('/', fn () => auth()->check()
    ? redirect()->route('dashboard')
    : inertia('welcome', ['canRegister' => (bool) config('crm.registration.enabled')]))->name('home');

// Public organization sign-up (no platform approval; the admin verifies their email).
Route::middleware('guest')->group(function () {
    Route::get('register', [OrganizationRegistrationController::class, 'create'])->name('organization-registration.create');
    Route::post('register', [OrganizationRegistrationController::class, 'store'])
        ->middleware('throttle:5,10')->name('organization-registration.store');
});

// Fortify's "home": organization staff get their dashboard, platform staff are sent to /platform.
// "verified": self-registered admins must confirm their email first (staff created by an admin
// or by the platform are verified on creation).
Route::get('dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

// "Log in as": back to the Client Admin's own account.
Route::post('impersonation/stop', [ImpersonationController::class, 'destroy'])->middleware('auth')->name('impersonation.stop');

require __DIR__.'/organization.php';
require __DIR__.'/platform.php';
require __DIR__.'/settings.php';
