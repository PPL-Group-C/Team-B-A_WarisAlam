<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** PBI-44: one use of the donated money, with evidence everybody can open. */
class TransparencyReport extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_used' => 'integer'];
    }

    public function evidenceUrl(): string
    {
        return Storage::disk('public')->url($this->evidence_path);
    }
}
