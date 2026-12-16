<?php

namespace Database\Factories;

use App\Enums\ConfirmationType;
use App\Models\ReportVerification;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Suara warga atas laporan (tabel report_verifications, PBI-28).
 * Dipakai lewat ReportVerificationFactory::new() untuk tes hitungan konfirmasi (PBI-30).
 *
 * @extends Factory<ReportVerification>
 */
class ReportVerificationFactory extends Factory
{
    protected $model = ReportVerification::class;

    public function definition(): array
    {
        return [
            'damage_report_id' => DamageReportFactory::new(),
            'user_id' => User::factory(),
            'verdict' => ConfirmationType::Confirm->value,
        ];
    }

    public function dispute(): static
    {
        return $this->state(['verdict' => ConfirmationType::Dispute->value]);
    }
}
