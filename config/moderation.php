<?php

return [
    // Akses moderasi memakai role spatie (moderator/admin), lihat Gate "moderate-reports".

    /** Jumlah kartu per halaman di antrean. */
    'queue_per_page' => 15,

    /** Severity minimum yang dihitung sebagai "Darurat". */
    'emergency_severity' => 4,

    /**
     * Ambang skor prioritas (App\Support\ReportPriority). Contoh: Level 4 baru masuk = 8
     * (Tinggi), Level 3 baru masuk = 6 (Sedang), Level 2 baru masuk = 4 (Rendah).
     */
    'priority' => [
        'high' => 8,
        'medium' => 5,
    ],

    /** Kandidat duplikat (tanpa AI): situs sama, radius & selisih waktu kirim. */
    'duplicate_radius_m' => 50,
    'duplicate_window_days' => 7,
];
