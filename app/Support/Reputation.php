<?php

namespace App\Support;

final class Reputation
{
    /** The total can go below zero internally, but what people see never does. */
    public static function score(int $points): int
    {
        return max(0, $points);
    }

    public static function tier(int $points): string
    {
        $score = self::score($points);
        $name = '';

        foreach (self::tiers() as $min => $label) {
            if ($score >= $min) {
                $name = $label;
            }
        }

        return $name;
    }

    /** @return array{label: string, min: int, remaining: int, percent: int}|null */
    public static function next(int $points): ?array
    {
        $score = self::score($points);
        $currentMin = 0;

        foreach (self::tiers() as $min => $label) {
            if ($min > $score) {
                return [
                    'label' => $label,
                    'min' => $min,
                    'remaining' => $min - $score,
                    'percent' => (int) floor(($score - $currentMin) / ($min - $currentMin) * 100),
                ];
            }

            $currentMin = $min;
        }

        return null; // already at the top tier
    }

    /** @return array<int, string> */
    private static function tiers(): array
    {
        $tiers = config('reputation.tiers');
        ksort($tiers);

        return $tiers;
    }
}
