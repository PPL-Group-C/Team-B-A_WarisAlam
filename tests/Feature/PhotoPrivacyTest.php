<?php

namespace Tests\Feature;

use App\Models\ReportPhoto;
use App\Models\User;
use App\Support\PhotoMetadata;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** A public photo must not tell where, when or with which phone it was taken. */
class PhotoPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_uploaded_photo_is_public_without_hidden_data(): void
    {
        Storage::fake('public');
        $site = HeritageSiteFactory::new()->create();

        $this->actingAs(User::factory()->create())->post(route('reports.store'), [
            'intent' => 'draft',
            'heritage_site_id' => $site->id,
            'photos' => [
                UploadedFile::fake()->createWithContent('hp.jpg', $this->phoneJpeg()),
                UploadedFile::fake()->createWithContent('layar.png', $this->png()),
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, ReportPhoto::count());
        foreach (ReportPhoto::pluck('path') as $path) {
            $stored = Storage::disk('public')->get($path);
            $this->assertStringNotContainsString('RAHASIA', $stored);
            $this->assertNotFalse(imagecreatefromstring($stored));
        }
    }

    public function test_picture_and_rotation_stay_the_same(): void
    {
        $original = $this->phoneJpeg();
        $clean = PhotoMetadata::strip($original);

        $this->assertSame($this->pixels($original), $this->pixels($clean));
        $this->assertStringContainsString("Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06", $clean);
        $this->assertSame($clean, PhotoMetadata::strip($clean), 'Cleaning twice must change nothing.');
        $this->assertSame($this->pixels($this->png()), $this->pixels(PhotoMetadata::strip($this->png())));
    }

    /** Negative: an unreadable file is refused instead of stored as it is. */
    public function test_damaged_photo_is_refused(): void
    {
        foreach (["\xFF\xD8\xFF\xE0", "\xFF\xD8rusak", 'bukan foto', substr($this->png(), 0, 40)] as $broken) {
            try {
                PhotoMetadata::strip($broken);
                $this->fail('A damaged file must be refused.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** A JPEG with rotation 6, hidden text in the Exif, XMP and comment parts, and a second file behind it. */
    private function phoneJpeg(): string
    {
        $segment = fn (string $marker, string $content) => "\xFF".$marker.pack('n', strlen($content) + 2).$content;
        $exif = "Exif\0\0II*\0".pack('VvvvVvvV', 8, 1, 0x0112, 3, 1, 6, 0, 0).'RAHASIA GPS';

        return "\xFF\xD8".$segment("\xE1", $exif).$segment("\xE1", "http://ns.adobe.com/xap/1.0/\0RAHASIA").$segment("\xFE", 'RAHASIA')
            .substr($this->image('imagejpeg'), 2).'RAHASIA';
    }

    private function png(): string
    {
        $text = "Comment\0RAHASIA";
        $chunk = pack('N', strlen($text)).'tEXt'.$text.pack('N', crc32('tEXt'.$text));

        return substr_replace($this->image('imagepng'), $chunk, 33, 0); // right after the header part
    }

    private function image(string $encoder): string
    {
        $image = imagecreatetruecolor(60, 40);
        for ($i = 0; $i < 300; $i++) {
            imagesetpixel($image, $i * 7 % 60, $i * 3 % 40, $i * 54321 % 0xFFFFFF);
        }

        ob_start();
        $encoder($image);

        return ob_get_clean();
    }

    private function pixels(string $bytes): string
    {
        ob_start();
        imagebmp(imagecreatefromstring($bytes));

        return md5(ob_get_clean());
    }
}
