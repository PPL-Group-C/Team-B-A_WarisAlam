<?php

namespace App\Http\Controllers;

use App\Enums\DamageCategory;
use App\Enums\ReportStatus;
use App\Services\ReportStatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Endpoint JSON agregasi grafik laporan kerusakan (PBI #40).
 *
 * Otorisasi peran & pembatasan yurisdiksi Agency diterapkan di backend.
 */
class ReportChartController extends Controller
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

        // Pastikan Agency tidak bisa meminta data provinsi di luar yurisdiksinya via parameter langsung.
        $statistics->assertProvinceAuthorized($user, $validated['province'] ?? null);

        return response()->json($statistics->reportChartsPayload($user, $validated));
    }
}
