<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ClinicChoiceController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\Platform;
use App\Http\Controllers\Settings\ConstantController;
use App\Http\Controllers\Settings\ConstantDetailController;
use App\Http\Controllers\Settings\MoveConstantDetailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/clinics', [ClinicChoiceController::class, 'index'])->name('clinics.choose');
    Route::post('/clinics/{ulid}', [ClinicChoiceController::class, 'store'])->name('clinics.switch');

    // Clinic workspace: every route below runs inside one clinic (see ResolveOrganization).
    Route::middleware('tenant')->group(function () {
        Route::redirect('/', '/dashboard');
        Route::get('/dashboard', DashboardController::class)->name('dashboard');

        Route::middleware('can:patients.view')->group(function () {
            Route::get('/patients', [PatientController::class, 'index'])->name('patients.index');
            Route::post('/patients/filter', [PatientController::class, 'filter'])->name('patients.filter');
        });

        Route::prefix('settings/constants')->name('settings.constants.')->middleware('can:settings.manage')->group(function () {
            Route::get('/', [ConstantController::class, 'index'])->name('index');
            Route::post('filter', [ConstantController::class, 'filter'])->name('filter');
            Route::post('{constant:code}/values', [ConstantDetailController::class, 'store'])->name('values.store');
            Route::patch('{constant:code}/values/{code}', [ConstantDetailController::class, 'update'])->name('values.update');
            Route::post('{constant:code}/values/{code}/move', MoveConstantDetailController::class)->name('values.move');
        });
    });

    // Platform console: the business that runs Vistora. No clinic, no patient data.
    Route::prefix('platform')->name('platform.')->middleware('platform')->group(function () {
        Route::get('/', Platform\DashboardController::class)->name('dashboard');

        Route::get('clinics', [Platform\ClinicController::class, 'index'])->name('clinics.index');
        Route::post('clinics/filter', [Platform\ClinicController::class, 'filter'])->name('clinics.filter');
        Route::post('clinics', [Platform\ClinicController::class, 'store'])->name('clinics.store');
        Route::get('clinics/{organization:ulid}', [Platform\ClinicController::class, 'show'])->name('clinics.show');
        Route::patch('clinics/{organization:ulid}/status', [Platform\ClinicController::class, 'updateStatus'])->name('clinics.status');
        Route::put('clinics/{organization:ulid}/subscription', [Platform\SubscriptionController::class, 'update'])->name('clinics.subscription');

        Route::get('plans', [Platform\PlanController::class, 'index'])->name('plans.index');
        Route::post('plans', [Platform\PlanController::class, 'store'])->name('plans.store');
        Route::put('plans/{plan:code}', [Platform\PlanController::class, 'update'])->name('plans.update');
    });
});
