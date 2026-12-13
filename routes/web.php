<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\TodayController;
use App\Http\Controllers\VisitController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/today');

Route::middleware(['auth'])->group(function () {
    Route::get('today', TodayController::class)->name('today');

    Route::get('patients', [PatientController::class, 'index'])->name('patients.index');
    Route::get('patients/{patient}', [PatientController::class, 'show'])->name('patients.show')->withTrashed();

    Route::get('appointments/new', [AppointmentController::class, 'create'])->name('appointments.create');
    Route::post('appointments', [AppointmentController::class, 'store'])->name('appointments.store');
    Route::post('appointments/{appointment}/check-in', [AppointmentController::class, 'checkIn'])->name('appointments.check-in');
    Route::post('appointments/{appointment}/no-show', [AppointmentController::class, 'noShow'])->name('appointments.no-show');
    Route::post('appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])->name('appointments.cancel');
    Route::post('appointments/{appointment}/start-visit', [AppointmentController::class, 'startVisit'])->name('appointments.start-visit');

    Route::get('visits/{visit}', [VisitController::class, 'show'])->name('visits.show');
    Route::put('visits/{visit}', [VisitController::class, 'update'])->name('visits.update');
    Route::post('visits/{visit}/invoice', [VisitController::class, 'invoice'])->name('visits.invoice');

    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::post('invoices/{invoice}/payments', [InvoiceController::class, 'collect'])->name('invoices.collect');
    Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
});
