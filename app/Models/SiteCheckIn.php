<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PBI-38: satu kunjungan warga ke situs yang sah (dalam radius check-in).
 */
class SiteCheckIn extends Model
{
    protected $table = 'site_checkins';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy_m' => 'integer',
            'distance_m' => 'integer',
        ];
    }

    /** Awal hari ini menurut zona waktu check-in (WIB), dalam zona waktu aplikasi. */
    public static function startOfToday(): Carbon
    {
        return now(config('adoption.checkin.timezone', 'Asia/Jakarta'))
            ->startOfDay()
            ->setTimezone(config('app.timezone'));
    }

    /** Check-in yang dilakukan hari ini (satu situs hanya sekali per hari). */
    public function scopeToday(Builder $query): void
    {
        $query->where($query->qualifyColumn('created_at'), '>=', self::startOfToday());
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(HeritageSite::class, 'heritage_site_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
