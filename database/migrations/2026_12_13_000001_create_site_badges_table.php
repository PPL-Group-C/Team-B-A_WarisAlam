<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PBI-39 (Raihan): badge yang sudah diraih warga per situs, mis. Site Guardian.
 * Badge yang sudah diberikan tidak dicabut lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_badges', function (Blueprint $t) {
            $t->id();
            $t->foreignId('heritage_site_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('type', 40);
            $t->string('reason', 20); // checkins | reports
            $t->timestamp('awarded_at');
            $t->timestamps();

            $t->unique(['heritage_site_id', 'user_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_badges');
    }
};
