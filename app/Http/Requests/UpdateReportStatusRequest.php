<?php

namespace App\Http\Requests;

use App\Enums\ReportStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * PBI-27: validasi tindak lanjut petugas instansi (Dalam Penanganan / Selesai)
 * beserta catatan dan foto bukti lapangan.
 */
class UpdateReportStatusRequest extends FormRequest
{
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
            'evidence_photos' => ['required_if:status,'.ReportStatus::Resolved->value, 'nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'evidence_photos.*' => ['image', 'mimes:jpg,jpeg,png', 'max:'.self::MAX_PHOTO_KB],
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
            'evidence_photos.required_if' => 'Unggah minimal 1 foto bukti penyelesaian.',
            'evidence_photos.max' => 'Maksimal 5 foto bukti.',
            'evidence_photos.*.image' => 'Berkas bukti harus berupa foto.',
            'evidence_photos.*.mimes' => 'Format foto bukti harus JPG atau PNG.',
            'evidence_photos.*.max' => 'Ukuran tiap foto bukti maksimal 10 MB.',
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

    /** @return list<UploadedFile> */
    public function evidencePhotos(): array
    {
        return array_values($this->file('evidence_photos', []));
    }
}
