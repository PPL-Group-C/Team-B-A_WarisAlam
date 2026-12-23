<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Http\UploadedFile;

/**
 * Aturan foto bukti penanganan yang sama untuk instansi (PBI-27) dan
 * konfirmasi selesai moderator (PBI-23): JPG/PNG, maksimal 5 foto @ 10 MB.
 */
trait ValidatesEvidencePhotos
{
    /**
     * @param  string  $requirement  aturan wajib, mis. "required" atau "required_if:status,resolved"
     * @return array<string, list<string>>
     */
    protected function evidencePhotoRules(string $requirement): array
    {
        return [
            'evidence_photos' => [$requirement, 'nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'evidence_photos.*' => ['image', 'mimes:jpg,jpeg,png', 'max:'.self::MAX_PHOTO_KB],
        ];
    }

    /** @return array<string, string> */
    protected function evidencePhotoMessages(): array
    {
        $required = 'Unggah minimal 1 foto bukti penyelesaian.';

        return [
            'evidence_photos.required' => $required,
            'evidence_photos.required_if' => $required,
            'evidence_photos.max' => 'Maksimal '.self::MAX_PHOTOS.' foto bukti.',
            'evidence_photos.*.image' => 'Berkas bukti harus berupa foto.',
            'evidence_photos.*.mimes' => 'Format foto bukti harus JPG atau PNG.',
            'evidence_photos.*.max' => 'Ukuran tiap foto bukti maksimal 10 MB.',
        ];
    }

    /** @return list<UploadedFile> */
    public function evidencePhotos(): array
    {
        return array_values($this->file('evidence_photos', []));
    }
}
