<?php

use App\Services\ThreatScoreService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// PBI-31: recalculate the threat score of every site.
Artisan::command('sites:recalculate-scores', function (ThreatScoreService $scores) {
    $this->info("Recalculated {$scores->recalculateAll()} sites.");
})->purpose('Recalculate the threat score of every heritage site');
