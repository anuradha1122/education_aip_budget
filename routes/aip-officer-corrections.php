<?php

use App\Http\Controllers\AipOfficerCorrectionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:manage-aip-assignments'])->group(function () {
    Route::get('/aip-activity-offices/{id}/correct-officer', [AipOfficerCorrectionController::class, 'edit'])->whereNumber('id')->name('aip-activity-offices.correct-officer');
    Route::put('/aip-activity-offices/{id}/correct-officer', [AipOfficerCorrectionController::class, 'update'])->whereNumber('id')->name('aip-activity-offices.update-officer');
});
