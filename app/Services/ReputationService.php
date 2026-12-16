<?php

namespace App\Services;

use App\Models\DamageReport;
use App\Models\ReputationEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReputationService
{
    /** Moderator decision: approved, rejected, duplicate. Call whenever the report's status changes. */
    public function syncModeration(DamageReport $report): void
    {
        $this->apply($report, 'moderation', $this->moderationOutcome($report));
    }

    /** Citizen verdict: verified or disputed. Call after a vote is added, changed or withdrawn. */
    public function syncCommunity(DamageReport $report): void
    {
        $status = DamageReport::withVerificationCounts()->find($report->id)?->verificationStatus();

        $this->apply($report, 'community', $status ? config("reputation.community.{$status}") : null);
    }

    /** Recalculate one user's running total from the ledger. */
    public function refresh(int $userId): void
    {
        User::whereKey($userId)->update([
            'reputation_points' => (int) ReputationEvent::where('user_id', $userId)->sum('points'),
        ]);
    }

    /** @return array{0: string, 1: int, 2: string}|null */
    private function moderationOutcome(DamageReport $report): ?array
    {
        if ($report->rejected_as_duplicate || $report->duplicate_of_id !== null) {
            return config('reputation.duplicate');
        }

        return config('reputation.moderation.'.$report->status);
    }

    /** Writes, replaces or removes the single event for (report, source), then refreshes the total. */
    private function apply(DamageReport $report, string $source, ?array $outcome): void
    {
        DB::transaction(function () use ($report, $source, $outcome) {
            $existing = ReputationEvent::where('damage_report_id', $report->id)
                ->where('source', $source)
                ->first();

            if ($outcome === null) {
                $existing?->delete();
            } else {
                [$name, $points, $reason] = $outcome;

                ReputationEvent::updateOrCreate(
                    ['damage_report_id' => $report->id, 'source' => $source],
                    ['user_id' => $report->user_id, 'outcome' => $name, 'points' => $points, 'reason' => $reason],
                );
            }

            $this->refresh($report->user_id);
        });
    }
}
