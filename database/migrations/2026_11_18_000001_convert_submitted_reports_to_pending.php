<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The report form used to save final submissions as "submitted", a status the
 * moderation flow does not know. Convert them so they appear in the queue.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('damage_reports')->where('status', 'submitted')->update(['status' => 'pending']);
    }

    public function down(): void
    {
        // Not reversible: "pending" rows created by moderation seeds are indistinguishable.
    }
};
