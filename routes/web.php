<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\Settings\ConstantController;
use App\Http\Controllers\Settings\ConstantDetailController;
use App\Http\Controllers\Settings\MoveConstantDetailController;
use Illuminate\Support\Facades\Route;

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
