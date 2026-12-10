<?php

use Illuminate\Support\Facades\Route;

// There is no public landing page: visitors go to the dashboard (or the login screen via the auth middleware).
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
