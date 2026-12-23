<?php

/*
| Adopsi situs, check-in GPS dan badge Site Guardian (Raihan, PBI-37..39).
*/

return [

    'checkin' => [
        // PBI-38: check-in hanya sah bila posisi warga berada dalam radius ini
        // (meter) dari titik situs. Situs bisa punya radius sendiri lewat kolom
        // heritage_sites.checkin_radius_m, misalnya taman nasional yang luas.
        'radius_m' => (int) env('CHECKIN_RADIUS_M', 500),

        // Satu check-in per situs per hari, dihitung dengan zona waktu ini,
        // supaya badge tidak bisa didapat dengan check-in berulang kali.
        'timezone' => env('CHECKIN_TIMEZONE', 'Asia/Jakarta'),
    ],

    'guardian' => [
        // PBI-39: badge Site Guardian untuk satu situs diberikan setelah
        // salah satu syarat ini terpenuhi di situs tersebut.
        'min_checkins' => (int) env('GUARDIAN_MIN_CHECKINS', 5),
        'min_verified_reports' => (int) env('GUARDIAN_MIN_VERIFIED_REPORTS', 3),
    ],

];
