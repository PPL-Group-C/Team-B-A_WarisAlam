<?php

namespace App\Console\Commands;

use App\Enums\ForwardingOutcome;
use App\Services\ReportForwardingService;
use Illuminate\Console\Command;

/** PBI-25: teruskan ulang laporan "Terverifikasi" yang belum punya instansi tujuan. */
class ForwardVerifiedReports extends Command
{
    protected $signature = 'reports:forward-verified';

    protected $description = 'Teruskan laporan terverifikasi yang tertunda ke instansi sesuai provinsi situs';

    public function handle(ReportForwardingService $forwarding): int
    {
        $summary = $forwarding->forwardPending();

        $this->info("Diteruskan: {$summary[ForwardingOutcome::Forwarded->value]} laporan.");
        $this->line("Belum ada instansi: {$summary[ForwardingOutcome::NoAgency->value]} laporan.");
        $this->line("Provinsi situs kosong: {$summary[ForwardingOutcome::MissingProvince->value]} laporan.");

        return self::SUCCESS;
    }
}
