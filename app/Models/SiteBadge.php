<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PBI-39: badge yang diraih warga di satu situs.
 */
class SiteBadge extends Model
{
    public const GUARDIAN = 'site_guardian';

    public const REASON_CHECKINS = 'checkins';

    public const REASON_REPORTS = 'reports';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'awarded_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(HeritageSite::class, 'heritage_site_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return match ($this->type) {
            self::GUARDIAN => 'Site Guardian',
            default => str($this->type)->headline()->toString(),
        };
    }

    /** Alasan badge diberikan, untuk ditampilkan ke warga. */
    public function reasonLabel(): string
    {
        return match ($this->reason) {
            self::REASON_CHECKINS => config('adoption.guardian.min_checkins').' kali check-in',
            self::REASON_REPORTS => config('adoption.guardian.min_verified_reports').' laporan terverifikasi',
            default => '-',
        };
    }
}
