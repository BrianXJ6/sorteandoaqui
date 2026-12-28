<?php

use App\Jobs\Payments\ReconcileActivationCharges;
use App\Jobs\Raffles\EnforceRaffleTimeCap;
use App\Jobs\Tickets\ReleaseExpiredReservations;
use App\Jobs\Tickets\SendPaymentReviewReminders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new ReleaseExpiredReservations())->everyMinute();
Schedule::job(new SendPaymentReviewReminders())->hourly();
Schedule::job(new EnforceRaffleTimeCap())->dailyAt('03:00');
Schedule::job(new ReconcileActivationCharges())->everyMinute();
