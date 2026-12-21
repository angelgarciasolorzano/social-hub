<?php

declare(strict_types=1);

use App\Modules\Admin\Data\HealthCheckResultData;
use App\Modules\Admin\Enums\HealthCheckArea;
use App\Modules\Admin\Enums\HealthCheckStatus;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Services\HealthBoardSummary;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResults;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 12:30:00'));
    app()->setLocale('en');
});

/**
 * A check of the board that needs attention.
 */
function attentionCheck(string $checkName, HealthCheckStatus $healthCheckStatus = HealthCheckStatus::Failed): HealthCheckResultData
{
    return new HealthCheckResultData($checkName, $checkName, $healthCheckStatus, HealthCheckArea::forCheck($checkName), '', '');
}

/**
 * A stored run of the given checks, each with its meta.
 *
 * @param  array<string, array<string, mixed>>  $metaByCheck
 */
function summaryRun(array $metaByCheck): StoredCheckResults
{
    return new StoredCheckResults(now(), collect($metaByCheck)->map(
        static fn (array $meta, string $checkName): StoredCheckResult => new StoredCheckResult(name: $checkName, status: 'ok', meta: $meta),
    )->values());
}

it('names the check that has been in its problem the longest', function (): void {
    storeHealthHistoryRun('Backups', 'ok', [], '2026-12-07 10:00:00');
    storeHealthHistoryRun('Backups', 'failed', [], '2026-12-07 11:00:00');
    storeHealthHistoryRun('Backups', 'failed', [], '2026-12-17 12:00:00');
    storeHealthHistoryRun('Redis', 'warning', [], '2026-12-17 09:00:00');
    storeHealthHistoryRun('Redis', 'warning', [], '2026-12-17 12:00:00');

    $oldestProblem = resolve(HealthBoardSummary::class)->forRun(null, [attentionCheck('Redis', HealthCheckStatus::Warning), attentionCheck('Backups')])['oldestProblem'];

    expect($oldestProblem)->toMatchArray(['checkName' => 'Backups', 'status' => HealthCheckStatus::Failed])
        ->and($oldestProblem['since'] ?? null)->toEqual(CarbonImmutable::parse('2026-12-07 11:00:00'));
});

it('shares the OK runs of all the checks over 24 hours, hour by hour, and 7 days', function (): void {
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-17 11:10:00');
    storeHealthHistoryRun('Cache', 'failed', [], '2026-12-17 11:20:00');
    storeHealthHistoryRun('Cache', 'skipped', [], '2026-12-17 11:30:00');
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-17 12:10:00');
    storeHealthHistoryRun('Redis', 'warning', [], '2026-12-14 12:00:00');

    $uptime = resolve(HealthBoardSummary::class)->forRun(null, [])['uptime'];

    expect($uptime['last24Hours'])->toBe(66.7)
        ->and($uptime['last7Days'])->toBe(50.0)
        ->and($uptime['hourly'])->toHaveCount(HealthBoardSummary::HOURS)
        ->and(array_slice($uptime['hourly'], -2))->toBe([50.0, 100.0])
        ->and($uptime['hourly'][0])->toBeNull();
});

it('picks the measurement closest to its failure limit and leaves out the ones without a limit', function (): void {
    config()->set('module.admin_monitoring.health.disk_failure_percentage', 90);

    $closestMeasurement = resolve(HealthBoardSummary::class)->forRun(summaryRun([
        'UsedDiskSpace' => ['disk_space_used_percentage' => 45],
        'DatabaseTableSize' => [
            'activity_log' => ['name' => 'activity_log', 'actualSize' => 300, 'maxSize' => 500],
            'jobs' => ['name' => 'jobs', 'actualSize' => 900, 'maxSize' => null],
        ],
    ]), [])['closestMeasurement'];

    expect($closestMeasurement)->toMatchArray(['checkName' => 'DatabaseTableSize', 'failureShare' => 0.6])
        ->and($closestMeasurement['measurement']->subject ?? null)->toBe('activity_log');
});

it('counts the unresolved incidents of the checks only, with the oldest one and the acknowledged ones', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne(['opened_at' => now()->subDays(3)]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Backups')->acknowledged()->createOne();
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->resolved()->createOne(['resolved_at' => now()->subHours(2)->startOfSecond()]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'backup:run')->resolved()->createOne();

    $openIncidents = resolve(HealthBoardSummary::class)->forRun(null, [])['openIncidents'];

    expect($openIncidents)->toMatchArray(['count' => 2, 'labels' => ['Redis', 'Backups'], 'acknowledgedCount' => 1])
        ->and($openIncidents['oldest']?->is($monitoringIncident))->toBeTrue()
        ->and($openIncidents['lastResolvedAt']?->equalTo(now()->subHours(2)->startOfSecond()))->toBeTrue();
});

it('has empty figures without runs, measurements or incidents', function (): void {
    expect(resolve(HealthBoardSummary::class)->forRun(summaryRun(['Redis' => []]), [attentionCheck('Redis')]))->toMatchArray([
        'oldestProblem' => null,
        'closestMeasurement' => null,
        'openIncidents' => ['count' => 0, 'labels' => [], 'oldest' => null, 'acknowledgedCount' => 0, 'lastResolvedAt' => null],
    ])->and(resolve(HealthBoardSummary::class)->forRun(null, [])['uptime'])->toMatchArray(['last24Hours' => null, 'last7Days' => null]);
});
