<?php

namespace App\Listeners;

use App\Enums\ReportStatus;
use App\Events\ReportStatusChanged;
use App\Notifications\ReportStatusUpdated;

/** PBI-34: every status change reaches the person who made the report. */
class NotifyReporter
{
    public function handle(ReportStatusChanged $event): void
    {
        // An approved report is usually forwarded at once (ForwardVerifiedReport); one message is enough then.
        if ($event->to === ReportStatus::Verified && $event->report->fresh()?->status !== ReportStatus::Verified->value) {
            return;
        }

        $event->report->user->notify(new ReportStatusUpdated($event->report, $event->to));
    }
}
