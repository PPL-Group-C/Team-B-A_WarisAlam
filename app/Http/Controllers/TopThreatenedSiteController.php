<?php

namespace App\Http\Controllers;

use App\Enums\SiteStatus;
use App\Services\ReportStatisticsService;
use App\Services\ThreatenedSitesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Endpoint JSON daftar situs paling terancam (PBI #41).
 *
 * Pembatasan hak akses Admin vs Agency diterapkan di backend.
 */
class TopThreatenedSiteController extends Controller
{
    public function index(
        Request $request,
        ThreatenedSitesService $sites,
        ReportStatisticsService $statistics,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user && $user->can('view-report-statistics'), 403);

        $validated = $request->validate([
            'province' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(SiteStatus::class)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.ThreatenedSitesService::MAX_LIMIT],
        ]);

        $statistics->assertProvinceAuthorized($user, $validated['province'] ?? null);

        $limit = (int) ($validated['limit'] ?? ThreatenedSitesService::DEFAULT_LIMIT);

        return response()->json($sites->topSites($user, [
            'province' => $validated['province'] ?? null,
            'site_status' => $validated['status'] ?? null,
        ], $limit));
    }
}
