<?php

namespace App\Enums;

/** Hasil percobaan meneruskan laporan ke instansi (PBI-25). */
enum ForwardingOutcome: string
{
    case Forwarded = 'forwarded';
    case NotVerified = 'not_verified';
    case MissingProvince = 'missing_province';
    case NoAgency = 'no_agency';

    public function isForwarded(): bool
    {
        return $this === self::Forwarded;
    }

    /** Penjelasan untuk moderator bila laporan belum dapat diteruskan. */
    public function message(?string $province = null): string
    {
        return match ($this) {
            self::Forwarded => "Laporan telah diteruskan ke instansi Provinsi {$province}.",
            self::NotVerified => 'Hanya laporan berstatus "Terverifikasi" yang dapat diteruskan ke instansi.',
            self::MissingProvince => 'Laporan belum dapat diteruskan karena provinsi situs belum diisi.',
            self::NoAgency => "Laporan belum dapat diteruskan karena belum ada petugas instansi aktif untuk Provinsi {$province}.",
        };
    }
}
