<?php

declare(strict_types=1);

namespace App\Modules\Admin\Database\Factories;

use App\Modules\Admin\Models\HealthCheckDailySummary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<HealthCheckDailySummary>
 */
class HealthCheckDailySummaryFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<HealthCheckDailySummary>
     */
    #[Override]
    protected $model = HealthCheckDailySummary::class;

    /**
     * Define the model's default state: a day of disk checks, all of them OK.
     *
     * @return array<string, mixed>
     *
     * @phpstan-return array<model-property<HealthCheckDailySummary>, mixed>
     */
    public function definition(): array
    {
        $usedPercentage = fake()->numberBetween(40, 60);

        return [
            'check_name' => 'UsedDiskSpace',
            'date' => CarbonImmutable::yesterday()->toDateString(),
            'status_counts' => ['ok' => 1440],
            'measurements' => [
                'disk_space_used_percentage' => ['min' => $usedPercentage, 'max' => $usedPercentage, 'last' => $usedPercentage],
            ],
        ];
    }

    /**
     * A summary of the given check on the given day.
     */
    public function forCheckOn(string $checkName, CarbonImmutable $date): static
    {
        return $this->state(['check_name' => $checkName, 'date' => $date->toDateString()]);
    }

    /**
     * A summary whose measurement ended the day at the given value.
     */
    public function withMeasurement(string $measurementKey, float $value): static
    {
        return $this->state(['measurements' => [$measurementKey => ['min' => $value, 'max' => $value, 'last' => $value]]]);
    }
}
