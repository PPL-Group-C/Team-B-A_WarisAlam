<?php

namespace App\Http\Controllers;

use App\Http\Resources\MapSiteResource;
use App\Models\HeritageSite;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MapController extends Controller
{
    /**
     * Columns read for the map. Reporter data is never included.
     */
    private const COLUMNS = ['id', 'name', 'type', 'category', 'province', 'city', 'latitude', 'longitude', 'status', 'threat_score'];

    /**
     * All sites for the public map, loaded once. Clustering and filtering
     * happen in the browser (NFR-01).
     */
    public function sites(): AnonymousResourceCollection
    {
        $sites = HeritageSite::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('name')
            ->get(self::COLUMNS);

        return MapSiteResource::collection($sites);
    }
}
