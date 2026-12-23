<?php

namespace Tests\Unit;

use App\Support\Geo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** PBI-38: jarak haversine untuk validasi radius check-in. */
class GeoTest extends TestCase
{
    public function test_distance_to_the_same_point_is_zero(): void
    {
        $this->assertSame(0.0, Geo::distanceMeters(-7.607874, 110.203751, -7.607874, 110.203751));
    }

    public function test_one_degree_of_latitude_is_about_111_km(): void
    {
        $this->assertEqualsWithDelta(111_195, Geo::distanceMeters(0, 0, 1, 0), 1);
    }

    public function test_distance_is_symmetric(): void
    {
        $there = Geo::distanceMeters(-7.607874, 110.203751, -7.752020, 110.491474);
        $back = Geo::distanceMeters(-7.752020, 110.491474, -7.607874, 110.203751);

        $this->assertEqualsWithDelta($there, $back, 0.001);
    }

    public function test_distance_between_borobudur_and_prambanan(): void
    {
        // Sekitar 35,5 km dalam garis lurus.
        $this->assertEqualsWithDelta(35_500, Geo::distanceMeters(-7.607874, 110.203751, -7.752020, 110.491474), 500);
    }

    /** @return array<string, array{float, string}> */
    public static function distances(): array
    {
        return [
            'nol' => [0, '0 m'],
            'ratusan meter' => [350.4, '350 m'],
            'dibulatkan ke 1 km' => [999.6, '1,0 km'],
            'tepat 1 km' => [1000, '1,0 km'],
            'kilometer' => [3249, '3,2 km'],
            'ribuan kilometer' => [1_234_567, '1.234,6 km'],
        ];
    }

    #[DataProvider('distances')]
    public function test_distance_is_formatted_in_indonesian(float $meters, string $expected): void
    {
        $this->assertSame($expected, Geo::formatDistance($meters));
    }
}
