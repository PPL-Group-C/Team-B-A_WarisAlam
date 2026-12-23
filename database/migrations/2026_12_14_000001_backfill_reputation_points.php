<?php

use App\Models\DamageReport;
use App\Services\ReputationService;
use Illuminate\Database\Migrations\Migration;

/**
 * Reports decided before the reputation feature existed have no ledger rows yet,
 * so their owners would stay at 0 points. Replay the rules once over existing data.
 * Safe to re-run: ReputationService keeps one row per (report, source).
 */
return new class extends Migration
{
    public function up(): void
    {
        $reputation = app(ReputationService::class);

        DamageReport::query()
            ->where('status', '!=', 'draft')
            ->chunkById(200, function ($reports) use ($reputation) {
                foreach ($reports as $report) {
                    $reputation->syncModeration($report);
                    $reputation->syncCommunity($report);
                }
            });
    }

    public function down(): void
    {
        // Nothing to undo: the ledger is dropped with the reputation_events table.
    }
};
