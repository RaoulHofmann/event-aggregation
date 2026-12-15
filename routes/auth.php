<?php

use App\Http\Controllers\Auth\AccountSecurityController;
use App\Http\Controllers\Auth\SupabaseSessionController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Http\Controllers\ConfirmedPasswordStatusController;
use Laravel\Fortify\Http\Controllers\ProfileInformationController;

/*
| Sign-in, sign-up, password resets and MFA run in the browser against
| Supabase Auth. These routes render those pages and turn a Supabase
| session into a Laravel session. Fortify's own routes are switched off.
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', fn () => Inertia::render('Auth/Login'))->name('login');
    Route::get('/register', fn () => Inertia::render('Auth/Register'))->name('register');
    Route::get('/forgot-password', fn () => Inertia::render('Auth/ForgotPassword'))->name('password.request');
});

// Supabase sends people here from email links and Google sign-in.
Route::get('/auth/callback', fn () => Inertia::render('Auth/Callback'))->name('auth.callback');
Route::get('/reset-password', fn () => Inertia::render('Auth/ResetPassword'))->name('password.reset');

Route::post('/auth/session', [SupabaseSessionController::class, 'store'])
    ->middleware('throttle:10,1')->name('auth.session');
Route::post('/logout', [SupabaseSessionController::class, 'destroy'])->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/user/confirm-password', fn () => Inertia::render('Auth/ConfirmPassword'))->name('password.confirm');
    Route::post('/user/confirm-password', [SupabaseSessionController::class, 'confirm'])
        ->middleware('throttle:10,1')->name('password.confirm.store');
    Route::get('/user/confirmed-password-status', [ConfirmedPasswordStatusController::class, 'show'])
        ->name('password.confirmation');
    Route::put('/user/profile-information', [ProfileInformationController::class, 'update'])
        ->name('user-profile-information.update');
    // These replace Jetstream's password-checking versions.
    Route::delete('/user/other-browser-sessions', [AccountSecurityController::class, 'signOutOtherSessions'])
        ->name('other-browser-sessions.destroy');
    Route::delete('/user', [AccountSecurityController::class, 'destroy'])->name('current-user.destroy');
});
