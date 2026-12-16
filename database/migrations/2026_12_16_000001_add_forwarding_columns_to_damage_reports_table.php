<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PBI-25: penerusan laporan terverifikasi ke instansi sesuai provinsi situs.
 * - forwarded_province: provinsi tujuan saat diteruskan (salinan, supaya riwayat tidak
 *   berubah bila data situs diedit kemudian). Dipakai juga oleh dasbor instansi (PBI-26).
 * - forwarded_at: waktu laporan diteruskan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('damage_reports', function (Blueprint $t) {
            $t->string('forwarded_province', 100)->nullable()->after('moderator_note')->index();
            $t->timestamp('forwarded_at')->nullable()->after('forwarded_province');
        });
    }

    public function down(): void
    {
        Schema::table('damage_reports', function (Blueprint $t) {
            $t->dropIndex(['forwarded_province']);
            $t->dropColumn(['forwarded_province', 'forwarded_at']);
        });
    }
};
