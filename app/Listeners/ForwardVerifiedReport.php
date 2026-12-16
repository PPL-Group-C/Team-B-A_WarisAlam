<?php

namespace App\Listeners;

use App\Enums\ReportStatus;
use App\Events\ReportStatusChanged;
use App\Services\ReportForwardingService;

/**
 * PBI-25: begitu moderator menyetujui laporan (status → Terverifikasi), sistem
 * langsung meneruskannya ke instansi sesuai provinsi situs.
 */
class ForwardVerifiedReport
{
    public function __construct(private readonly ReportForwardingService $forwarding) {}

    public function handle(ReportStatusChanged $event): void
    {
        if ($event->to !== ReportStatus::Verified) {
            return;
        }

        $this->forwarding->forward($event->report->fresh());
    }
}
