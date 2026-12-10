<?php

use App\Http\Controllers\ProgrammeActualController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get(
        '/programme-actuals',
        [ProgrammeActualController::class, 'index']
    )->name('programme-actuals.index');

    Route::get(
        '/programme-actuals/{id}',
        [ProgrammeActualController::class, 'show']
    )
        ->whereNumber('id')
        ->name('programme-actuals.show');

    Route::put(
        '/programme-actuals/{id}',
        [ProgrammeActualController::class, 'update']
    )
        ->whereNumber('id')
        ->name('programme-actuals.update');
});