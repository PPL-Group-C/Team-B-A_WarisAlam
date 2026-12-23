<?php

namespace App\Observers;

use App\Models\DamageReport;
use App\Services\ReputationService;

class DamageReportObserver
{
    public function __construct(private ReputationService $reputation) {}

    public function saved(DamageReport $report): void
    {
        $decisionChanged = $report->wasChanged(['status', 'rejected_as_duplicate', 'duplicate_of_id']);

        if ($report->wasRecentlyCreated || $decisionChanged) {
            $this->reputation->syncModeration($report);
        }
    }
}
