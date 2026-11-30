<?php

use App\Support\TestDatabaseSafety;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('larissama:verify-test-database', function (): void {
    TestDatabaseSafety::assertSafe();
    $this->info('The disposable Larissama test database is safe.');
})->purpose('Verify the isolated disposable test database');

Schedule::command('udev:dispatch-pending-customers')->everyMinute()->withoutOverlapping();
Schedule::command('udev:sync-invoices')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('udev:recover-invoices')->everyThirtyMinutes()->withoutOverlapping(15);
