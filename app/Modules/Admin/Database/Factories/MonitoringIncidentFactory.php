<?php

declare(strict_types=1);

namespace App\Modules\Admin\Database\Factories;

use App\Modules\Admin\Enums\MonitoringIncidentKind;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<MonitoringIncident>
 */
class MonitoringIncidentFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<MonitoringIncident>
     */
    #[Override]
    protected $model = MonitoringIncident::class;

    /**
     * Define the model's default state: an open critical failure of the Redis check that nobody announced yet. A
     * target has one active incident of each kind, so several of them need `forTarget()`.
     *
     * @return array<string, mixed>
     *
     * @phpstan-return array<model-property<MonitoringIncident>, mixed>
     */
    public function definition(): array
    {
        return [
            'target_type' => MonitoringTargetType::HealthCheck,
            'target_key' => 'Redis',
            'subject' => null,
            'kind' => MonitoringIncidentKind::Failure,
            'severity' => MonitoringSeverity::Critical,
            'status' => MonitoringIncidentStatus::Open,
            'message' => 'Could not connect to Redis.',
            'active_key' => MonitoringIncident::activeKeyFor(MonitoringTargetType::HealthCheck, 'Redis', MonitoringIncidentKind::Failure),
            'opened_at' => CarbonImmutable::now()->subMinutes(10),
            'acknowledged_at' => null,
            'acknowledged_by_user_id' => null,
            'resolved_at' => null,
            'resolved_by_user_id' => null,
            'recovered_at' => null,
            'notified_severity' => null,
            'resolution_notified_at' => null,
        ];
    }

    /**
     * A failure of the given health check or scheduled task.
     */
    public function forTarget(MonitoringTargetType $monitoringTargetType, string $targetKey): static
    {
        return $this->state([
            'target_type' => $monitoringTargetType,
            'target_key' => $targetKey,
            'active_key' => MonitoringIncident::activeKeyFor($monitoringTargetType, $targetKey, MonitoringIncidentKind::Failure),
        ]);
    }

    /**
     * A table that grows much faster than the week before.
     */
    public function anomaly(string $tableName = 'activity_log'): static
    {
        return $this->state([
            'target_type' => MonitoringTargetType::HealthCheck,
            'target_key' => 'DatabaseTableSize',
            'subject' => $tableName,
            'kind' => MonitoringIncidentKind::Anomaly,
            'severity' => MonitoringSeverity::Warning,
            'message' => null,
            'active_key' => MonitoringIncident::activeKeyFor(
                MonitoringTargetType::HealthCheck,
                'DatabaseTableSize',
                MonitoringIncidentKind::Anomaly,
                $tableName,
            ),
        ]);
    }

    /**
     * Under review by an administrator.
     */
    public function acknowledged(): static
    {
        return $this->state([
            'status' => MonitoringIncidentStatus::Acknowledged,
            'acknowledged_at' => CarbonImmutable::now(),
            'acknowledged_by_user_id' => User::factory(),
        ]);
    }

    /**
     * Resolved on its own when the problem went away.
     */
    public function resolved(): static
    {
        return $this->state([
            'status' => MonitoringIncidentStatus::Resolved,
            'active_key' => null,
            'resolved_at' => CarbonImmutable::now(),
            'recovered_at' => CarbonImmutable::now(),
        ]);
    }

    /**
     * Resolved by an administrator while its target still fails.
     */
    public function resolvedByHand(): static
    {
        return $this->state([
            'status' => MonitoringIncidentStatus::Resolved,
            'resolved_at' => CarbonImmutable::now(),
            'resolved_by_user_id' => User::factory(),
        ]);
    }
}
