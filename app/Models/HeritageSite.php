<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class HeritageSite extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['facts' => 'array'];
    }

    protected static function booted(): void
    {
        // The database deletes the photo rows by itself, so remember the files first.
        static::deleting(fn (self $site) => $site->load('photos'));
        static::deleted(fn (self $site) => Storage::disk('public')->delete($site->photos->pluck('path')->all()));
    }

    public function photos(): HasMany
    {
        return $this->hasMany(SitePhoto::class)->ordered();
    }

    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class);
    }

    public function transparencyReports(): HasMany
    {
        return $this->hasMany(TransparencyReport::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(DamageReport::class);
    }

    // ---- Adopsi, check-in & badge (Raihan, PBI-37..39) --------------------

    public function adoptions(): HasMany
    {
        return $this->hasMany(SiteAdoption::class);
    }

    /** Warga yang mengadopsi situs ini, mis. untuk notifikasi perubahan status (PBI-36). */
    public function adopters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'site_adoptions')->withTimestamps();
    }

    public function checkIns(): HasMany
    {
        return $this->hasMany(SiteCheckIn::class);
    }

    public function badges(): HasMany
    {
        return $this->hasMany(SiteBadge::class);
    }

    /** Apakah warga ini sudah mengadopsi situs ini (PBI-37). */
    public function isAdoptedBy(User $user): bool
    {
        return $this->adoptions()->where('user_id', $user->id)->exists();
    }

    /** Apakah warga ini sudah check-in di situs ini hari ini (PBI-38). */
    public function hasCheckInTodayBy(User $user): bool
    {
        return $this->checkIns()->where('user_id', $user->id)->today()->exists();
    }

    /** Radius check-in situs ini dalam meter (PBI-38). */
    public function checkinRadius(): int
    {
        return (int) ($this->checkin_radius_m ?: config('adoption.checkin.radius_m', 500));
    }
}
