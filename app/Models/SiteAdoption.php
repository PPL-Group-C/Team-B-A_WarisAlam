<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Warga yang mengadopsi (mengikuti) situs. Jumlahnya tampil di detail situs
 * (PBI-14); adopsi dan berhenti adopsi lewat SiteAdoptionController (PBI-37).
 */
class SiteAdoption extends Model
{
    protected $guarded = [];

    public function site(): BelongsTo
    {
        return $this->belongsTo(HeritageSite::class, 'heritage_site_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
