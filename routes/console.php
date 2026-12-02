<?php

use App\Support\RetentionRecords;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

if (RetentionRecords::cleanupEnabled()) {
    // Hostinger's PHP CLI cannot launch a child process from the scheduler.
    Schedule::call(fn (): bool => Artisan::call('resume-studio:retention-cleanup') === 0)
        ->name('resume-studio:retention-cleanup')
        ->dailyAt('03:15')
        ->timezone('Asia/Manila');
}
