<?php

namespace App\Support;

use App\Enums\ConfirmationType;
use Illuminate\Database\Eloquent\Builder;

/**
 * Skor prioritas laporan untuk urutan otomatis (revisi Sprint 1: "mana yang mendesak").
 *
 * skor = tingkat kerusakan × 2
 *      + konfirmasi warga (maks. 3)
 *      − bantahan warga (maks. 3)
 *      + lama menunggu (≥ 24 jam: +1, ≥ 48 jam: +2)
 *
 * Skor dihitung di SQL (kolom priority_score) supaya urutan dan label selalu sama
 * dan paginasi tetap benar. Ambang label ada di config/moderation.php.
 */
final class ReportPriority
{
    public const HIGH = 'high';
    public const MEDIUM = 'medium';
    public const LOW = 'low';

    /** Batas bobot konfirmasi/bantahan agar satu faktor tidak mendominasi. */
    public const VOTE_CAP = 3;

    /** Tambahkan kolom priority_score ke query laporan. */
    public static function select(Builder $query): Builder
    {
        $table = $query->getModel()->getTable();
        $now = now();

        // Sumber suara sama dengan DamageReport::scopeWithConfirmationCounts (relasi verifications).
        $relation = $query->getModel()->verifications();
        $votesTable = $relation->getRelated()->getTable();
        $foreignKey = $relation->getForeignKeyName();
        $votes = fn (string $type) => "(SELECT COUNT(*) FROM {$votesTable} pv"
            ." WHERE pv.{$foreignKey} = {$table}.id AND pv.verdict = '{$type}')";
        $capped = fn (string $sql) => 'CASE WHEN '.$sql.' > '.self::VOTE_CAP.' THEN '.self::VOTE_CAP.' ELSE '.$sql.' END';

        $expression = 'COALESCE('.$table.'.severity, 0) * 2'
            .' + '.$capped($votes(ConfirmationType::Confirm->value))
            .' - '.$capped($votes(ConfirmationType::Dispute->value))
            .' + CASE WHEN '.$table.'.submitted_at <= ? THEN 2 WHEN '.$table.'.submitted_at <= ? THEN 1 ELSE 0 END';

        return $query->selectRaw("({$expression}) as priority_score", [
            $now->copy()->subHours(48),
            $now->copy()->subHours(24),
        ]);
    }

    /** Urutkan dari skor tertinggi; skor sama → yang lebih lama menunggu lebih dulu. */
    public static function orderByScore(Builder $query): Builder
    {
        return $query->orderByDesc('priority_score');
    }

    public static function level(?int $score): string
    {
        $score ??= 0;

        return match (true) {
            $score >= config('moderation.priority.high', 8) => self::HIGH,
            $score >= config('moderation.priority.medium', 5) => self::MEDIUM,
            default => self::LOW,
        };
    }

    public static function label(string $level): string
    {
        return match ($level) {
            self::HIGH => 'Prioritas Tinggi',
            self::MEDIUM => 'Prioritas Sedang',
            default => 'Prioritas Rendah',
        };
    }

    /** Kelas Tailwind untuk lencana prioritas (palet yang sama dengan lencana tingkat kerusakan). */
    public static function badge(string $level): string
    {
        return match ($level) {
            self::HIGH => 'bg-danger-bg text-danger-ink',
            self::MEDIUM => 'bg-amber-100 text-amber-800',
            default => 'bg-slate-100 text-slate-600',
        };
    }

    /** Penjelasan singkat untuk atribut title pada lencana. */
    public static function explanation(): string
    {
        return 'Dihitung dari tingkat kerusakan, konfirmasi dan bantahan warga, serta lama laporan menunggu.';
    }
}
