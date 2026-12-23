<?php

use App\Services\ThreatScoreService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// PBI-31/32: recalculate the threat score and status of every site.
Artisan::command('sites:recalculate-scores', function (ThreatScoreService $scores) {
    $this->info("Recalculated {$scores->recalculateAll()} sites.");
})->purpose('Recalculate the threat score and status of every heritage site');

// PBI-33: needs `php artisan schedule:work` locally, or cron running `schedule:run` every minute on a server.
Schedule::command('sites:recalculate-scores')->hourly();

// PBI-35: sends the waiting emails, so no separate `queue:work` has to stay open.
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping(5);
