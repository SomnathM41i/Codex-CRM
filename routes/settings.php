<?php

use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Settings\NotificationSettingsController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('settings/notifications', [NotificationSettingsController::class, 'edit'])->name('notification-settings.edit');
    Route::put('settings/notifications', [NotificationSettingsController::class, 'update'])->name('notification-settings.update');

    // The user's own notifications (§11): the bell polls "summary".
    Route::controller(NotificationController::class)->prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('summary', 'summary')->middleware('throttle:30,1')->name('summary');
        Route::post('read-all', 'readAll')->name('read-all');
        Route::get('{notification}/open', 'open')->whereUuid('notification')->name('open');
    });
});

Route::middleware(['auth', 'verified'])->group(function () {
    // No self-service account deletion: users are deactivated by an administrator and never
    // deleted, so their calls, notes and assignments keep their author (decision L / audit).

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});
