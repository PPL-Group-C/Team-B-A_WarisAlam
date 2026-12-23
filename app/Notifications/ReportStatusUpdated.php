<?php

namespace App\Notifications;

use App\Enums\ReportStatus;
use App\Models\DamageReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** PBI-34 (in the app) and PBI-35 (by email): tells the reporter that their report moved to another status. */
class ReportStatusUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public DamageReport $report, public ReportStatus $status) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * The bell is updated at once. The email waits in the queue, so a slow or broken mail server never blocks the moderator.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        return (new MailMessage)
            ->from(config('mail.from.address'), 'WarisAlam')
            ->subject($data['title'])
            ->view('emails.report-status', [
                'name' => $notifiable->name,
                'title' => $data['title'],
                'body' => $data['body'],
                'link' => url($data['url']),
            ]);
    }

    /** @return array{title: string, body: string, url: string} */
    public function toArray(object $notifiable): array
    {
        // The moderator's approval note is for the agency only, so it is never part of the text.
        [$title, $body] = match ($this->status) {
            ReportStatus::Verified => ['Laporan disetujui', 'Laporan Anda sudah diperiksa dan disetujui moderator.'],
            ReportStatus::Forwarded => ['Laporan disetujui dan diteruskan', "Laporan Anda diteruskan ke instansi Provinsi {$this->report->forwarded_province}."],
            ReportStatus::InProgress => ['Laporan sedang ditangani', 'Instansi sudah mulai menindaklanjuti laporan Anda.'],
            ReportStatus::Resolved => ['Laporan selesai ditangani', 'Penanganan kerusakan yang Anda laporkan sudah selesai.'],
            ReportStatus::Rejected => ['Laporan ditolak', 'Alasan: '.Str::limit((string) $this->report->rejection_reason, 200)],
            ReportStatus::Pending => ['Laporan menunggu verifikasi', 'Laporan Anda akan diperiksa moderator.'],
        };

        return [
            'title' => $title.': '.$this->report->site->name,
            'body' => $body,
            'url' => route('reports.show', $this->report, false),
        ];
    }
}
