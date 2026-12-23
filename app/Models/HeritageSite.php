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

    public function adopters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'site_adoptions');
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
}
