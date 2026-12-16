<?php

declare(strict_types=1);

namespace App\Modules\Admin\Database\Factories;

use App\Modules\Admin\Enums\MonitoringReportFormat;
use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<MonitoringReport>
 */
class MonitoringReportFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<MonitoringReport>
     */
    #[Override]
    protected $model = MonitoringReport::class;

    /**
     * Define the model's default state: a PDF report of the system that is still being generated.
     *
     * @return array<string, mixed>
     *
     * @phpstan-return array<model-property<MonitoringReport>, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => MonitoringReportType::System,
            'format' => MonitoringReportFormat::Pdf,
            'target_key' => null,
            'period_days' => 7,
            'locale' => PreferredLocale::ENGLISH,
            'status' => MonitoringReportStatus::Pending,
            'disk' => null,
            'path' => null,
            'size' => null,
            'requested_by_user_id' => User::factory(),
            'generated_at' => null,
        ];
    }

    /**
     * Ready to download. It does not create the file.
     */
    public function ready(string $path = 'monitoring-reports/report.pdf'): static
    {
        return $this->state([
            'status' => MonitoringReportStatus::Ready,
            'disk' => 'local',
            'path' => $path,
            'size' => 2048,
            'generated_at' => CarbonImmutable::now(),
        ]);
    }

    /**
     * The generation failed, so it has no file.
     */
    public function failed(): static
    {
        return $this->state(['status' => MonitoringReportStatus::Failed]);
    }
}
