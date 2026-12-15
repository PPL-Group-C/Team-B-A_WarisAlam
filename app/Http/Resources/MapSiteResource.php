<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MapSiteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'category' => $this->category,
            'province' => $this->province,
            'city' => $this->city,
            'lat' => (float) $this->latitude,
            'lng' => (float) $this->longitude,
            'status' => $this->status,
            'threat_score' => (float) $this->threat_score,
            'detail_url' => route('sites.show', $this->resource),
        ];
    }
}
