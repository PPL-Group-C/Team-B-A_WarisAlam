<?php

namespace Tests\Unit;

use App\Services\ReportStatisticsService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class ReportStatisticsServiceTest extends TestCase
{
    public function test_normalize_filters_falls_back_to_default_period_for_unknown_values(): void
    {
        $service = new ReportStatisticsService;

        $normalized = $service->normalizeFilters([
            'period' => 'invalid_period',
            'province' => '  Jawa Barat  ',
            'category' => '',
            'status' => null,
        ]);

        $this->assertSame(ReportStatisticsService::PERIOD_12_MONTHS, $normalized['period']);
        $this->assertSame('Jawa Barat', $normalized['province']);
        $this->assertNull($normalized['category']);
        $this->assertNull($normalized['status']);
    }

    public function test_describe_period_formats_custom_and_preset_labels(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 10:00:00', config('app.timezone')));

        $service = new ReportStatisticsService;

        $this->assertSame('12 Bulan Terakhir', $service->describePeriod(['period' => '12_months']));
        $this->assertSame('Tahun Berjalan (2026)', $service->describePeriod(['period' => 'this_year']));
        $this->assertSame(
            '01/10/2026 – 30/11/2026',
            $service->describePeriod([
                'period' => 'custom',
                'start_date' => '2026-10-01',
                'end_date' => '2026-11-30',
            ])
        );

        CarbonImmutable::setTestNow();
    }
}
