<?php

declare(strict_types=1);

namespace App\Modules\Admin\Database\Factories;

use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringTarget;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<MonitoringTarget>
 */
class MonitoringTargetFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<MonitoringTarget>
     */
    #[Override]
    protected $model = MonitoringTarget::class;

    /**
     * Define the model's default state: the Redis check with a changed severity and its notices on.
     *
     * @return array<string, mixed>
     *
     * @phpstan-return array<model-property<MonitoringTarget>, mixed>
     */
    public function definition(): array
    {
        return [
            'target_type' => MonitoringTargetType::HealthCheck,
            'target_key' => 'Redis',
            'severity' => MonitoringSeverity::Warning,
            'silenced_until' => null,
            'silence_reason' => null,
            'silenced_by_user_id' => null,
        ];
    }

    /**
     * The settings of the given health check or scheduled task.
     */
    public function forTarget(MonitoringTargetType $monitoringTargetType, string $targetKey): static
    {
        return $this->state(['target_type' => $monitoringTargetType, 'target_key' => $targetKey]);
    }

    /**
     * Silenced by an administrator until the given moment, or until tomorrow.
     */
    public function silenced(?CarbonImmutable $until = null): static
    {
        return $this->state([
            'silenced_until' => $until ?? CarbonImmutable::now()->addDay(),
            'silence_reason' => 'Planned maintenance',
            'silenced_by_user_id' => User::factory(),
        ]);
    }
}
