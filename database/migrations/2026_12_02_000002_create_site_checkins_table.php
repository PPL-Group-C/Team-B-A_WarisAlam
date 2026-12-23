<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PBI-38 (Raihan): kunjungan warga ke situs yang tercatat lewat GPS.
 * Hanya check-in yang sah (dalam radius) yang disimpan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_checkins', function (Blueprint $t) {
            $t->id();
            $t->foreignId('heritage_site_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->decimal('latitude', 10, 7);
            $t->decimal('longitude', 10, 7);
            $t->unsignedInteger('accuracy_m')->nullable();
            $t->unsignedInteger('distance_m');
            $t->timestamps();

            $t->index(['user_id', 'heritage_site_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_checkins');
    }
};
