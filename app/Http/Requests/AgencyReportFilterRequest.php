<?php

namespace App\Http\Requests;

use App\Enums\DamageCategory;
use App\Http\Controllers\AgencyReportController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PBI-26: validasi filter dasbor instansi (/instansi).
 * Hak akses sudah dicek oleh Gate "handle-agency-reports" di routes/agency.php.
 */
class AgencyReportFilterRequest extends FormRequest
{
    /** Nilai bawaan bila filter tidak diisi. */
    public const DEFAULTS = [
        'status' => 'active',
        'sort' => 'priority',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(AgencyReportController::STATUSES))],
            'province' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::enum(DamageCategory::class)],
            'severity' => ['nullable', 'integer', 'between:1,5'],
            'sort' => ['nullable', Rule::in(array_keys(AgencyReportController::SORTS))],
            'report' => ['nullable', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'status.in' => 'Status yang dipilih tidak tersedia.',
            'category.enum' => 'Kategori yang dipilih tidak tersedia.',
            'severity.between' => 'Tingkat kerusakan harus Level 1 sampai Level 5.',
            'sort.in' => 'Urutan yang dipilih tidak tersedia.',
        ];
    }

    /**
     * Filter yang sudah divalidasi: isian kosong dibuang, lalu dilengkapi nilai bawaan.
     *
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        $filled = array_filter(
            $this->validated(),
            fn ($value) => $value !== null && $value !== '',
        );

        return $filled + self::DEFAULTS;
    }
}
