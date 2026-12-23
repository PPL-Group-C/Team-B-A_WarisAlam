<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesEvidencePhotos;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PBI-23: konfirmasi selesai oleh moderator. Aturannya sama dengan instansi
 * (PBI-27): status Selesai wajib disertai catatan dan minimal 1 foto bukti.
 */
class ResolveReportRequest extends FormRequest
{
    use ValidatesEvidencePhotos;

    public const MAX_PHOTOS = UpdateReportStatusRequest::MAX_PHOTOS;

    public const MAX_PHOTO_KB = UpdateReportStatusRequest::MAX_PHOTO_KB;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('moderate-reports');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'resolution_note' => ['required', 'string', 'min:10', 'max:2000'],
            ...$this->evidencePhotoRules('required'),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'resolution_note.required' => 'Catatan penyelesaian wajib diisi.',
            'resolution_note.min' => 'Catatan penyelesaian minimal :min karakter.',
            'resolution_note.max' => 'Catatan penyelesaian maksimal :max karakter.',
            ...$this->evidencePhotoMessages(),
        ];
    }

    public function note(): string
    {
        return trim($this->validated('resolution_note'));
    }
}
