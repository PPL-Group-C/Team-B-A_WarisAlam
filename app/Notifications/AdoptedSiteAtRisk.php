<?php

namespace App\Notifications;

use App\Enums\SiteStatus;
use App\Models\HeritageSite;
use Illuminate\Notifications\Notification;

/** PBI-36: tells an adopter that their site got worse and is now "Waspada" or "Terancam". */
class AdoptedSiteAtRisk extends Notification
{
    public function __construct(private readonly HeritageSite $site) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{title: string, body: string, url: string} */
    public function toArray(object $notifiable): array
    {
        $status = SiteStatus::from($this->site->status);

        return [
            'title' => "Situs adopsi Anda kini {$status->label()}: {$this->site->name}",
            'body' => $status->description(),
            'url' => route('sites.show', $this->site, false),
        ];
    }
}
