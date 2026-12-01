<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Run every minute; the service checks the Sri Lanka calendar date and locks
// each year before changing its status. Configure the server scheduler to run.
Artisan::command('financial-years:close-expired', function (\App\Services\FinancialYearService $service) {
    $this->info('Automatically closed '.$service->closeExpiredAutomatically().' financial year(s).');
})->purpose('Automatically close financial years after their end date');

\Illuminate\Support\Facades\Schedule::command('financial-years:close-expired')->everyMinute()->withoutOverlapping();
