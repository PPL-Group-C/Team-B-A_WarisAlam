<?php

namespace App\Http\Requests;

use App\Enums\ReportStatus;
use App\Http\Requests\Concerns\ValidatesEvidencePhotos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PBI-27: validasi tindak lanjut petugas instansi (Dalam Penanganan / Selesai)
 * beserta catatan dan foto bukti lapangan.
 */
class UpdateReportStatusRequest extends FormRequest
{
    use ValidatesEvidencePhotos;

    public const MAX_PHOTOS = 5;

    public const MAX_PHOTO_KB = 10240;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('handle-agency-reports');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([ReportStatus::InProgress->value, ReportStatus::Resolved->value])],
            'note' => ['required', 'string', 'min:10', 'max:2000'],
            // Status Selesai wajib disertai minimal 1 foto bukti.
            ...$this->evidencePhotoRules('required_if:status,'.ReportStatus::Resolved->value),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'status.required' => 'Status tindak lanjut wajib dipilih.',
            'status.in' => 'Status tindak lanjut harus Dalam Penanganan atau Selesai.',
            'note.required' => 'Catatan tindak lanjut wajib diisi.',
            'note.min' => 'Catatan tindak lanjut minimal :min karakter.',
            'note.max' => 'Catatan tindak lanjut maksimal :max karakter.',
            ...$this->evidencePhotoMessages(),
        ];
    }

    public function targetStatus(): ReportStatus
    {
        return ReportStatus::from($this->validated('status'));
    }

    public function note(): string
    {
        return trim($this->validated('note'));
    }
}
