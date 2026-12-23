<?php

namespace Tests\Browser\Concerns;

use App\Enums\DamageCategory;
use App\Enums\ReportStatus;
use App\Models\DamageReport;
use App\Models\HeritageSite;
use App\Models\User;
use App\Support\ReportPresenter;
use Closure;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Database\Factories\ReportPhotoFactory;
use Database\Factories\ReportVerificationFactory;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use ReflectionMethod;
use Tests\Concerns\CreatesRoleUsers;

/**
 * Moderasi laporan: data uji untuk test Dusk moderasi.
 *
 * Memakai DatabaseTruncation. Test moderasi MENULIS ke
 * database (setujui, tolak, tandai duplikat), jadi wajib dijalankan dengan
 * .env.dusk.local yang menunjuk ke database khusus Dusk (warisalam_dusk).
 * Tabel database itu dikosongkan sebelum setiap test. Server
 * (php artisan serve) harus berjalan di APP_URL. Akun moderator uji diberi
 * role "moderator" (spatie), sama seperti akun moderator asli.
 */
trait ModerationTestData
{
    use CreatesRoleUsers, DatabaseTruncation;

    protected const PHOTO_DIR = 'reports/dusk';

    protected User $moderator;

    /** Dipanggil otomatis oleh Laravel sebelum setiap test. */
    protected function setUpModerationTestData(): void
    {
        $this->moderator = $this->userWithRole('moderator', ['name' => 'Rina Moderator', 'email' => 'moderator@warisalam.test']);
    }

    /** Dipanggil otomatis oleh Laravel setelah setiap test. */
    protected function tearDownModerationTestData(): void
    {
        Storage::disk('public')->deleteDirectory(self::PHOTO_DIR);

        // Foto bukti penanganan/penyelesaian yang diunggah lewat browser.
        foreach (Storage::disk('public')->directories('reports') as $dir) {
            Storage::disk('public')->deleteDirectory($dir.'/progress');
        }
        @array_map('unlink', glob(storage_path('app/dusk-uploads/*')) ?: []);
    }

    /**
     * Jalankan test seperti biasa (DuskTestCase menyimpan screenshot bukti),
     * lalu beri nomor TC di depan nama file supaya urut sama dengan sheet:
     * evidence/TC.Moderasi.001_PBI22_ModerationQueueTest-test_....png
     */
    public function browse(Closure $callback)
    {
        parent::browse($callback);

        $case = $this->testCaseId();
        $dir = Browser::$storeScreenshotsAt.'/evidence';
        $prefix = class_basename(static::class).'-'.$this->name();

        if ($case === null) {
            return;
        }

        foreach (glob($dir.'/'.$prefix.'*.png') ?: [] as $file) {
            $target = $dir.'/'.$case.'_'.basename($file);
            @unlink($target);
            rename($file, $target);
        }
    }

    /** Nomor TC dari komentar di atas method test, mis. "TC.Moderasi.001". */
    protected function testCaseId(): ?string
    {
        $doc = (string) (new ReflectionMethod($this, $this->name()))->getDocComment();

        return preg_match('/TC\.[A-Za-z]+\.\d+/', $doc, $m) ? $m[0] : null;
    }

    /** Pengaman: jangan pernah mengosongkan database kerja (mis. warisalam). */
    protected function beforeTruncatingDatabase(): void
    {
        $database = (string) DB::connection()->getDatabaseName();

        if (! str_ends_with($database, '_dusk')) {
            $this->fail("Test Dusk moderasi mengosongkan tabel, jadi hanya boleh memakai database *_dusk (sekarang: \"{$database}\"). Buat .env.dusk.local dengan DB_DATABASE=warisalam_dusk.");
        }
    }

    // ---- Pembuat data -----------------------------------------------------

    protected function site(string $name, array $attributes = []): HeritageSite
    {
        return HeritageSiteFactory::new()->create(['name' => $name] + $attributes);
    }

    /**
     * Laporan dengan waktu kirim tertentu. $minutesAgo makin besar = makin lama.
     */
    protected function report(array $attributes = [], int $minutesAgo = 60, ?HeritageSite $site = null, float $offsetMeters = 0): DamageReport
    {
        $factory = DamageReportFactory::new()->submittedAt(Carbon::now()->subMinutes($minutesAgo));

        if ($site) {
            $factory = $factory->atSite($site, $offsetMeters);
        }

        return $factory->create($attributes + [
            'category' => DamageCategory::Vandalism,
            'severity' => 3,
        ]);
    }

    protected function pending(array $attributes = [], int $minutesAgo = 60, ?HeritageSite $site = null, float $offsetMeters = 0): DamageReport
    {
        return $this->report($attributes + ['status' => ReportStatus::Pending->value], $minutesAgo, $site, $offsetMeters);
    }

    /** Laporan yang sudah diteruskan ke instansi sebuah provinsi (PBI-25), untuk dasbor instansi. */
    protected function forwardedTo(string $province, array $attributes = [], int $minutesAgo = 60, ?string $siteName = null, string $status = 'forwarded'): DamageReport
    {
        $site = $this->site($siteName ?? 'Situs '.$province.' '.uniqid(), ['province' => $province]);

        return $this->report(array_merge([
            'status' => $status,
            'forwarded_province' => $province,
            'forwarded_at' => Carbon::now()->subMinutes($minutesAgo),
        ], $attributes), $minutesAgo, $site);
    }

    /** Laporan $child sudah ditandai duplikat dari $parent (status Ditolak). */
    protected function markedDuplicate(DamageReport $child, DamageReport $parent): DamageReport
    {
        $child->forceFill([
            'status' => ReportStatus::Rejected->value,
            'duplicate_of_id' => $parent->id,
            'rejected_as_duplicate' => true,
            'rejection_reason' => 'Duplikat dari laporan '.ReportPresenter::code($parent->id).'.',
        ])->save();

        return $child;
    }

    /** Foto bukti yang benar-benar ada di disk "public" supaya tampil di browser. */
    protected function photo(DamageReport $report, string $name = 'IMG_20261117_091500.JPG'): void
    {
        $path = self::PHOTO_DIR.'/'.$report->id.'-'.uniqid().'.jpg';
        Storage::disk('public')->put($path, $this->sampleJpeg($name));

        ReportPhotoFactory::new()->create([
            'damage_report_id' => $report->id,
            'path' => $path,
            'original_name' => $name,
            'exif_valid' => true,
        ]);
    }

    /** Berkas JPG nyata di disk untuk diunggah lewat input file browser (foto bukti). */
    protected function evidenceFile(string $name = 'bukti-selesai.jpg'): string
    {
        $path = storage_path('app/dusk-uploads/'.$name);
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, $this->sampleJpeg('FOTO BUKTI SELESAI'));

        return $path;
    }

    /** Gambar contoh berwarna (bukan kotak hitam) supaya terlihat jelas di screenshot bukti. */
    private function sampleJpeg(string $label): string
    {
        $image = imagecreatetruecolor(800, 600);

        for ($y = 0; $y < 600; $y++) {
            $shade = (int) (60 + $y / 600 * 120);
            imageline($image, 0, $y, 799, $y, imagecolorallocate($image, 4, $shade, 45 + (int) ($shade / 3)));
        }

        $white = imagecolorallocate($image, 255, 255, 255);
        imagefilledrectangle($image, 250, 220, 550, 380, imagecolorallocate($image, 232, 247, 236));
        imagestring($image, 5, 300, 280, 'FOTO BUKTI (DUSK)', imagecolorallocate($image, 4, 68, 45));
        imagestring($image, 4, 20, 570, $label, $white);

        ob_start();
        imagejpeg($image, null, 85);
        imagedestroy($image);

        return (string) ob_get_clean();
    }

    protected function votes(DamageReport $report, int $confirms, int $disputes = 0): void
    {
        ReportVerificationFactory::new()->count($confirms)->create(['damage_report_id' => $report->id]);
        ReportVerificationFactory::new()->dispute()->count($disputes)->create(['damage_report_id' => $report->id]);
    }
}
