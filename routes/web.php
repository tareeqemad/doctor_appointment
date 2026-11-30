<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PatientController;
use Illuminate\Support\Facades\Route;

// TODO: wrap in ->middleware(['auth', 'tenant']) once authentication and multi-tenancy are in place.
Route::redirect('/', '/dashboard');
Route::get('/dashboard', DashboardController::class)->name('dashboard');

Route::get('/patients', [PatientController::class, 'index'])->name('patients.index');
Route::post('/patients/filter', [PatientController::class, 'filter'])->name('patients.filter');
