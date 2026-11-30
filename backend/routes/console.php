<?php

use App\Services\PlanLimits;
use App\Services\TestAttemptService;
use App\Services\TestNotifier;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('attempts:finalize-expired', function (TestAttemptService $service) {
    $this->info($service->finalizeExpired().' expired attempt(s) finalized.');
})->purpose('Grade and close attempts whose server-side timer has run out');

Artisan::command('subscriptions:expire', function (PlanLimits $limits) {
    $this->info($limits->expireEndedSubscriptions().' subscription(s) expired.');
})->purpose('Mark subscriptions past their end date as expired');

Artisan::command('notifications:test-reminders', function (TestNotifier $notifier) {
    $this->info(json_encode($notifier->sendDueReminders()));
})->purpose('Send upcoming, opened and deadline reminders for published tests');

Schedule::command('notifications:test-reminders')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('subscriptions:expire')->dailyAt('00:05')->withoutOverlapping();
Schedule::command('attempts:finalize-expired')->everyMinute()->withoutOverlapping();
Schedule::command('queue:prune-failed --hours=168')->daily();
