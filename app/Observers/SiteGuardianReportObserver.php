<?php

namespace App\Observers;

use App\Enums\ReportStatus;
use App\Models\DamageReport;
use App\Services\SiteGuardianService;

/**
 * PBI-39: saat laporan lolos moderasi, periksa apakah pelapornya kini
 * memenuhi syarat badge Site Guardian di situs tersebut.
 */
class SiteGuardianReportObserver
{
    public function __construct(private SiteGuardianService $guardian) {}

    public function saved(DamageReport $report): void
    {
        if (! $report->wasRecentlyCreated && ! $report->wasChanged('status')) {
            return;
        }

        if (! in_array($report->statusEnum(), ReportStatus::accepted(), true) || $report->is_anonymous) {
            return;
        }

        if ($report->user && $report->site) {
            $this->guardian->evaluate($report->user, $report->site);
        }
    }
}
