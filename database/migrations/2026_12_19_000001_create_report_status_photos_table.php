<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PBI-27: foto bukti penanganan/penyelesaian dari petugas instansi.
 * Terpisah dari report_photos (foto awal pelapor & validasi EXIF moderasi).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_status_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('report_status_history_id')->constrained('report_status_histories')->cascadeOnDelete();
            $t->string('path');
            $t->string('original_name');
            $t->unsignedInteger('size_kb');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_status_photos');
    }
};
