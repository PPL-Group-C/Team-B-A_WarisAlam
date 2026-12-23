<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PBI-38 (Raihan): radius check-in per situs. Kosong = pakai radius bawaan
 * config('adoption.checkin.radius_m'). Situs yang luas (taman nasional)
 * bisa diberi radius lebih besar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('heritage_sites', function (Blueprint $t) {
            $t->unsignedInteger('checkin_radius_m')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('heritage_sites', function (Blueprint $t) {
            $t->dropColumn('checkin_radius_m');
        });
    }
};
