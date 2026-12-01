<?php

use App\Http\Controllers\AipActivityCorrectionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:create-aip-activity'])->group(function () {
    Route::get('/aip-activities/{id}/edit', [AipActivityCorrectionController::class, 'edit'])->whereNumber('id')->name('aip-activities.edit');
    Route::put('/aip-activities/{id}', [AipActivityCorrectionController::class, 'update'])->whereNumber('id')->name('aip-activities.update');
});
