<?php

namespace App\Services;

use App\Enums\ReportStatus;
use App\Enums\SiteStatus;
use App\Models\DamageReport;
use App\Models\HeritageSite;
use App\Notifications\AdoptedSiteAtRisk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * PBI-31 (FR-23): threat score of a site from its verified, non-duplicate reports.
 * Resolved reports no longer count: that damage has been repaired.
 *
 * score = Σ (severity × verification weight × 0.5^(age in days / 30))
 *
 * PBI-32 (FR-24): the site status follows the new score.
 * PBI-36: adopters hear about it when that status gets worse.
 */
class ThreatScoreService
{
    public const HALF_LIFE_DAYS = 30;

    /** The proposal names this weight but gives no values; keys are DamageReport::verificationStatus(). */
    public const WEIGHTS = ['verified' => 1.5, 'unverified' => 1.0, 'disputed' => 0.5];

    /** All or nothing: a failed run keeps the previous scores and statuses (UC-24). Returns the number of sites. */
    public function recalculateAll(): int
    {
        return DB::transaction(function () {
            $now = now();
            $total = 0;

            HeritageSite::query()
                ->with(['reports' => fn ($reports) => $reports
                    ->whereIn('status', ReportStatus::values([ReportStatus::Verified, ReportStatus::Forwarded, ReportStatus::InProgress]))
                    ->notDuplicate()
                    ->withVerificationCounts()])
                ->chunkById(200, function ($sites) use ($now, &$total) {
                    foreach ($sites as $site) {
                        $score = round($site->reports->sum(fn (DamageReport $report) => $this->reportScore($report, $now)), 2);

                        $previousScore = (float) $site->threat_score;

                        $site->update([
                            'threat_score' => $score,
                            'status' => SiteStatus::fromScore($score)->value,
                            'score_updated_at' => $now,
                        ]);
                        $total++;

                        // A lower score can also change the status, but that is good news.
                        if ($site->wasChanged('status') && $score > $previousScore) {
                            Notification::send($site->adopters()->where('is_active', true)->get(), new AdoptedSiteAtRisk($site));
                        }
                    }
                });

            return $total;
        });
    }

    /** Needs the counts from DamageReport::withVerificationCounts(). */
    private function reportScore(DamageReport $report, Carbon $now): float
    {
        $ageInDays = max(0, ($report->submitted_at ?? $report->created_at)->diffInDays($now));

        return $report->severity
            * self::WEIGHTS[$report->verificationStatus()]
            * 0.5 ** ($ageInDays / self::HALF_LIFE_DAYS);
    }
}
