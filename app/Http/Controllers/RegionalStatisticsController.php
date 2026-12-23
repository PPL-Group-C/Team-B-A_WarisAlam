<?php

namespace App\Http\Controllers;

use App\Enums\DamageCategory;
use App\Enums\ReportStatus;
use App\Services\ReportStatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Endpoint JSON statistik laporan per wilayah (PBI #42).
 *
 * Pembatasan yurisdiksi Agency diterapkan di backend.
 */
class RegionalStatisticsController extends Controller
{
    public function index(Request $request, ReportStatisticsService $statistics): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->can('view-report-statistics'), 403);

        $validated = $request->validate([
            'period' => ['nullable', Rule::in(array_keys($statistics->periodOptions()))],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'province' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::enum(DamageCategory::class)],
            'status' => ['nullable', Rule::in([
                ReportStatisticsService::STATUS_VERIFIED_GROUP,
                'submitted',
                ...ReportStatus::values(),
            ])],
        ]);

        $statistics->assertProvinceAuthorized($user, $validated['province'] ?? null);

        return response()->json($statistics->regionalStatistics($user, $validated));
    }
}
