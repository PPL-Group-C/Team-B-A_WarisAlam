<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportStatusPhoto extends Model
{
    protected $guarded = [];

    public function history(): BelongsTo
    {
        return $this->belongsTo(ReportStatusHistory::class, 'report_status_history_id');
    }
}
