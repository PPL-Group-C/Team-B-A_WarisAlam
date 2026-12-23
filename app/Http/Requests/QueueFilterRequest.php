<?php

namespace App\Http\Requests;

use App\Enums\DamageCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Dasar filter antrean laporan: dasbor moderasi (/moderasi) dan dasbor instansi (/instansi).
 * Hak akses sudah dicek oleh Gate pada grup rute masing-masing.
 */
abstract class QueueFilterRequest extends FormRequest
{
    /**
     * Nilai bawaan bila filter tidak diisi.
     *
     * @return array<string, string>
     */
    abstract protected function defaults(): array;

    /**
     * Aturan filter khusus dasbor (status, urutan, dan sebagainya).
     *
     * @return array<string, mixed>
     */
    abstract protected function dashboardRules(): array;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::enum(DamageCategory::class)],
            'severity' => ['nullable', 'integer', 'between:1,5'],
            'report' => ['nullable', 'integer'],
            ...$this->dashboardRules(),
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

        return $filled + $this->defaults();
    }
}
