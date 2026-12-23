<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Services\MonitoringIncidentStats;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-23 12:00:00'));
});

/**
 * An incident of the given target that started at the given moment.
 *
 * @param  array<model-property<MonitoringIncident>, mixed>  $attributes
 */
function statsIncident(string $targetKey, string $openedAt, array $attributes = []): void
{
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, $targetKey)->createOne([
        'opened_at' => CarbonImmutable::parse($openedAt),
        ...$attributes,
    ]);
}

it('counts the unresolved incidents and how many of them are critical', function (): void {
    statsIncident('Redis', '2026-12-23 11:00:00');
    statsIncident('Queue', '2026-12-23 11:00:00', ['severity' => MonitoringSeverity::Warning]);
    statsIncident('Backups', '2026-12-23 11:00:00', ['status' => MonitoringIncidentStatus::Acknowledged, 'acknowledged_at' => now()]);
    statsIncident('Database', '2026-12-23 11:00:00', ['status' => MonitoringIncidentStatus::Resolved, 'active_key' => null, 'resolved_at' => now()]);

    $summary = resolve(MonitoringIncidentStats::class)->summary();

    expect($summary['unresolved'])->toBe(3)
        ->and($summary['critical'])->toBe(2);
});

it('averages how long the incidents of the last 30 days took to be taken and resolved', function (): void {
    statsIncident('Redis', '2026-12-20 10:00:00', [
        'status' => MonitoringIncidentStatus::Resolved,
        'active_key' => null,
        'acknowledged_at' => CarbonImmutable::parse('2026-12-20 10:10:00'),
        'resolved_at' => CarbonImmutable::parse('2026-12-20 11:00:00'),
    ]);
    statsIncident('Queue', '2026-12-21 10:00:00', [
        'status' => MonitoringIncidentStatus::Acknowledged,
        'acknowledged_at' => CarbonImmutable::parse('2026-12-21 10:30:00'),
    ]);
    statsIncident('Backups', '2026-12-22 10:00:00', [
        'status' => MonitoringIncidentStatus::Resolved,
        'active_key' => null,
        'resolved_at' => CarbonImmutable::parse('2026-12-22 12:00:00'),
    ]);
    statsIncident('Database', '2026-11-01 10:00:00', [
        'status' => MonitoringIncidentStatus::Resolved,
        'active_key' => null,
        'acknowledged_at' => CarbonImmutable::parse('2026-11-01 15:00:00'),
        'resolved_at' => CarbonImmutable::parse('2026-11-02 10:00:00'),
    ]);

    $summary = resolve(MonitoringIncidentStats::class)->summary();

    expect($summary['timeToAcknowledge'])->toBe(['averageSeconds' => 20 * 60, 'count' => 2])
        ->and($summary['timeToResolve'])->toBe(['averageSeconds' => 90 * 60, 'count' => 2]);
});

it('has no average, instead of zero, when nothing was taken or resolved in 30 days', function (): void {
    statsIncident('Redis', '2026-12-23 11:00:00');
    statsIncident('Database', '2026-11-01 10:00:00', [
        'status' => MonitoringIncidentStatus::Resolved,
        'active_key' => null,
        'acknowledged_at' => CarbonImmutable::parse('2026-11-01 10:00:00'),
        'resolved_at' => CarbonImmutable::parse('2026-11-01 10:00:00'),
    ]);

    $summary = resolve(MonitoringIncidentStats::class)->summary();

    expect($summary['timeToAcknowledge'])->toBe(['averageSeconds' => null, 'count' => 0])
        ->and($summary['timeToResolve'])->toBe(['averageSeconds' => null, 'count' => 0]);
});

it('marks a target that opened 3 incidents in 7 days, without counting older ones', function (): void {
    foreach (['2026-12-17 08:00:00', '2026-12-20 08:00:00', '2026-12-23 08:00:00'] as $openedAt) {
        statsIncident('Redis', $openedAt, ['status' => MonitoringIncidentStatus::Resolved, 'active_key' => null, 'resolved_at' => now()]);
    }

    foreach (['2026-12-15 08:00:00', '2026-12-21 08:00:00', '2026-12-22 08:00:00'] as $openedAt) {
        statsIncident('Queue', $openedAt, ['status' => MonitoringIncidentStatus::Resolved, 'active_key' => null, 'resolved_at' => now()]);
    }

    MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'Redis')->count(2)->sequence(
        ['opened_at' => CarbonImmutable::parse('2026-12-22 08:00:00'), 'active_key' => null],
        ['opened_at' => CarbonImmutable::parse('2026-12-23 08:00:00')],
    )->create();

    expect(resolve(MonitoringIncidentStats::class)->repeatCounts())->toBe([
        MonitoringTargetType::HealthCheck->value => ['Redis' => 3],
    ]);
});

it('marks nothing when no target repeats', function (): void {
    expect(resolve(MonitoringIncidentStats::class)->repeatCounts())
        ->toBeEmpty();
});
