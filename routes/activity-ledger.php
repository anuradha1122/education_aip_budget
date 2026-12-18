<?php

use App\Http\Controllers\ActivityLedgerController;
use App\Http\Controllers\SubjectSummaryController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get(
        '/activity-ledger',
        [ActivityLedgerController::class, 'index']
    )->name('activity-ledger.index');

    Route::get(
        '/activity-ledger/{id}',
        [ActivityLedgerController::class, 'show']
    )
        ->whereNumber('id')
        ->name('activity-ledger.show');

    Route::get(
        '/activity-ledger/{id}/history',
        [ActivityLedgerController::class, 'history']
    )
        ->whereNumber('id')
        ->name('activity-ledger.history');

    Route::get(
        '/activity-ledger/{id}/export/excel',
        [ActivityLedgerController::class, 'excel']
    )
        ->whereNumber('id')
        ->name('activity-ledger.excel');

    Route::get(
        '/subject-summary',
        [SubjectSummaryController::class, 'index']
    )->name('subject-summary.index');

    Route::get(
        '/subject-summary/export/all-programmes',
        [SubjectSummaryController::class, 'exportAllProgrammes']
    )->name('subject-summary.export.all-programmes');

});