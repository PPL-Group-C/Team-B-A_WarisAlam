<?php

namespace App\Console\Commands;

use App\Services\SiteGuardianService;
use Illuminate\Console\Command;

/**
 * PBI-39: berikan badge Site Guardian untuk data yang sudah ada sebelum
 * fitur badge aktif (mis. setelah seeding data demo).
 */
class SyncSiteGuardianBadges extends Command
{
    protected $signature = 'sites:sync-guardian-badges';

    protected $description = 'Award Site Guardian badges to citizens who already meet the check-in or verified report requirement';

    public function handle(SiteGuardianService $guardian): int
    {
        $this->info("Awarded {$guardian->syncAll()} new Site Guardian badges.");

        return self::SUCCESS;
    }
}
