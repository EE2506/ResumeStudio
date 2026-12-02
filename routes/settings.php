<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])
        ->middleware('cache.headers:private;no_store')->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])
        ->middleware('throttle:6,1,account-privacy')->name('profile.destroy');
    Route::post('settings/profile/export', [ProfileController::class, 'authorizeExport'])
        ->middleware('throttle:6,1,account-privacy')->block(10, 10)->name('profile.export.authorize');
    Route::get('settings/profile/export', [ProfileController::class, 'export'])
        ->block(10, 10)->name('profile.export');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        /* @chisel-password-confirmation */
        ->middleware(RequirePassword::class)
        /* @end-chisel-password-confirmation */
        ->middleware('cache.headers:private;no_store')
        ->name('security.edit');

    Route::delete('settings/security/sessions', [SecurityController::class, 'revokeSessions'])
        ->middleware([RequirePassword::class, 'throttle:10,1'])
        ->name('security.sessions.revoke');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');
});

/* @chisel-passkeys */
if (Features::enabled(Features::passkeys())) {
    Route::get('.well-known/passkey-endpoints', function () {
        return response()->json([
            'enroll' => route('security.edit'),
            'manage' => route('security.edit'),
        ]);
    })->name('well-known.passkeys');
}
/* @end-chisel-passkeys */
