<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\Settings\ConstantController;
use App\Http\Controllers\Settings\ConstantDetailController;
use App\Http\Controllers\Settings\MoveConstantDetailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth')->name('logout');

// TODO: wrap in ->middleware(['auth', 'tenant']) once authentication and multi-tenancy are in place.
Route::redirect('/', '/dashboard');
Route::get('/dashboard', DashboardController::class)->name('dashboard');

Route::get('/patients', [PatientController::class, 'index'])->name('patients.index');
Route::post('/patients/filter', [PatientController::class, 'filter'])->name('patients.filter');

Route::prefix('settings/constants')->name('settings.constants.')->group(function () {
    Route::get('/', [ConstantController::class, 'index'])->name('index');
    Route::post('filter', [ConstantController::class, 'filter'])->name('filter');
    Route::post('{constant:code}/values', [ConstantDetailController::class, 'store'])->name('values.store');
    Route::patch('{constant:code}/values/{code}', [ConstantDetailController::class, 'update'])->name('values.update');
    Route::post('{constant:code}/values/{code}/move', MoveConstantDetailController::class)->name('values.move');
});
