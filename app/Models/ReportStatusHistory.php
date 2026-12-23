<?php

namespace App\Models;

use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReportStatusHistory extends Model
{
    protected $fillable = ['report_id', 'from_status', 'to_status', 'changed_by', 'note'];

    protected function casts(): array
    {
        return [
            'from_status' => ReportStatus::class,
            'to_status' => ReportStatus::class,
        ];
    }

    /** The note, unless it was written for staff only (the approval note is meant for the agency). */
    public function publicNote(): ?string
    {
        return in_array($this->to_status, [ReportStatus::Forwarded, ReportStatus::InProgress, ReportStatus::Resolved], true)
            ? $this->note
            : null;
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(DamageReport::class, 'report_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ReportStatusPhoto::class, 'report_status_history_id');
    }
}
