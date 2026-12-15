<?php

/*
 | Reputation rules. Change numbers here, not in code.
 |
 | 'moderation' is keyed by the value stored in damage_reports.status.
 | Check these keys against your ReportStatus enum values and adjust them.
 | A status that is not listed here (draft, submitted, pending...) earns nothing.
 */
return [
    'moderation' => [
        'approved' => ['approved', 10, 'Laporan disetujui moderator'],
        'verified' => ['approved', 10, 'Laporan disetujui moderator'],
        // Later stages of the moderation flow are still "approved"; if they were
        // missing, forwarding a report would delete its points.
        'forwarded' => ['approved', 10, 'Laporan disetujui moderator'],
        'in_progress' => ['approved', 10, 'Laporan disetujui moderator'],
        'resolved' => ['approved', 10, 'Laporan disetujui moderator'],
        'rejected' => ['rejected', -10, 'Laporan ditolak moderator'],
    ],

    // Applies when rejected_as_duplicate is true or duplicate_of_id is set.
    'duplicate' => ['duplicate', -2, 'Laporan ditandai duplikat'],

    // Result of citizen confirmations / disputes.
    'community' => [
        'verified' => ['verified', 5, 'Laporan dikonfirmasi warga'],
        'disputed' => ['disputed', -5, 'Laporan disanggah warga'],
    ],

    // Minimum score => tier name.
    'tiers' => [
        0 => 'Relawan Baru',
        100 => 'Relawan Pratama',
        500 => 'Relawan Madya',
        1000 => 'Relawan Utama',
    ],
];
