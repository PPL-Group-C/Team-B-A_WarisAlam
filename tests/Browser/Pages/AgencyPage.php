<?php

namespace Tests\Browser\Pages;

use App\Support\ReportPresenter;
use Laravel\Dusk\Browser;

/**
 * PBI-26: dasbor petugas instansi (/instansi).
 */
class AgencyPage extends Page
{
    public function __construct(private readonly array $query = []) {}

    public function url(): string
    {
        return '/instansi'.($this->query ? '?'.http_build_query($this->query) : '');
    }

    public function assert(Browser $browser): void
    {
        $browser->assertPathIs('/instansi')
            ->assertSee('Dasbor Laporan Wilayah');
    }

    /**
     * @return array<string, string>
     */
    public function elements(): array
    {
        return [
            // Kotak cari di bar filter (bukan kotak cari global di header).
            '@search' => 'section form input[name="q"]',
            '@list' => '[aria-labelledby="agency-list-title"]',
            '@total' => '[data-testid="agency-total"]',
            '@region' => '[data-testid="agency-region"]',
            '@detail' => '[data-agency-report]',
            '@empty' => '[data-testid="agency-empty"]',
            '@no-region' => '[data-testid="no-region"]',
            '@lightbox' => '[aria-label="Foto diperbesar"]',
        ];
    }

    /** Isi bar filter lalu klik Terapkan. Kunci: q, status, province, category, severity, sort. */
    public function filter(Browser $browser, array $filters): void
    {
        foreach ($filters as $field => $value) {
            $field === 'q'
                ? $browser->type('@search', $value)
                : $browser->select($field, $value);
        }

        $browser->waitForReload(fn (Browser $b) => $b->press('Terapkan'))
            ->waitFor('@list');
    }

    /** Klik kartu laporan dan tunggu panel detailnya terbuka. */
    public function openReport(Browser $browser, int $id): void
    {
        $browser->click(self::card($id))
            ->waitFor('[data-agency-report="'.$id.'"]');
    }

    /** Urutan ID kartu di daftar, dari atas ke bawah. */
    public static function listIds(Browser $browser): array
    {
        return $browser->script(
            'return [...document.querySelectorAll("[data-agency-card]")].map(e => Number(e.dataset.agencyCard));'
        )[0];
    }

    public static function card(int $id): string
    {
        return '[data-agency-card="'.$id.'"]';
    }

    public static function stat(string $slug): string
    {
        return '[data-stat="'.$slug.'"]';
    }

    public static function code(int $id): string
    {
        return ReportPresenter::code($id);
    }
}
