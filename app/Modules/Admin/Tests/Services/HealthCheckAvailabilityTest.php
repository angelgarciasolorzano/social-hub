<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\HealthCheckDailySummaryFactory;
use App\Modules\Admin\Models\HealthCheckDailySummary;
use App\Modules\Admin\Services\HealthCheckAvailability;
use App\Modules\Admin\Services\HealthCheckHistory;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00'));
});

/**
 * @param  array<string, int>  $statusCounts
 */
function storeAvailabilitySummary(string $checkName, string $date, array $statusCounts): void
{
    /** @var HealthCheckDailySummaryFactory $healthCheckDailySummaryFactory */
    $healthCheckDailySummaryFactory = HealthCheckDailySummary::factory();
    $healthCheckDailySummaryFactory->createOne(['check_name' => $checkName, 'date' => $date, 'status_counts' => $statusCounts]);
}

function availabilityOf(string $checkName, string $firstDay, string $lastDay = '2026-12-14'): ?float
{
    return resolve(HealthCheckAvailability::class)->percentage($checkName, CarbonImmutable::parse($firstDay), CarbonImmutable::parse($lastDay));
}

it('matches the uptime of the history over the same runs', function (): void {
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-08 09:00:00');
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-10 09:00:00');
    storeHealthHistoryRun('Redis', 'warning', [], '2026-12-12 09:00:00');
    storeHealthHistoryRun('Redis', 'skipped', [], '2026-12-13 09:00:00');
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-14 09:00:00');

    expect(availabilityOf('Redis', '2026-12-08'))->toBe(50.0)
        ->and(availabilityOf('Redis', '2026-12-08'))->toBe(resolve(HealthCheckHistory::class)->uptimePercentage('Redis', 7 * 24));
});

it('adds the summarized days to the days the history still holds', function (): void {
    storeAvailabilitySummary('Redis', '2026-11-20', ['ok' => 6, 'failed' => 2, 'skipped' => 90]);
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-13 09:00:00');
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-14 09:00:00');

    expect(availabilityOf('Redis', '2026-11-15'))->toBe(80.0);
});

it('counts a day with a summary and history only once', function (): void {
    storeAvailabilitySummary('Redis', '2026-12-13', ['ok' => 3, 'failed' => 1]);
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-13 09:00:00');

    expect(availabilityOf('Redis', '2026-12-13'))->toBe(75.0);
});

it('reads today from the history even when today was already summarized', function (): void {
    storeAvailabilitySummary('Redis', '2026-12-14', ['ok' => 1]);
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-14 09:00:00');
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-14 10:00:00');

    expect(availabilityOf('Redis', '2026-12-14'))->toBe(50.0);
});

it('includes both days of the period and nothing outside it', function (): void {
    storeAvailabilitySummary('Redis', '2026-11-30', ['failed' => 1]);
    storeAvailabilitySummary('Redis', '2026-12-01', ['ok' => 1]);
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-10 23:59:59');
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-11 00:00:00');

    expect(availabilityOf('Redis', '2026-12-01', '2026-12-10'))->toBe(50.0);
});

it('gives no percentage to a check without runs that count', function (): void {
    storeHealthHistoryRun('Horizon', 'skipped', [], '2026-12-14 09:00:00');
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-14 09:00:00');

    expect(availabilityOf('Horizon', '2026-12-01'))->toBeNull()
        ->and(availabilityOf('Database', '2026-12-01'))->toBeNull()
        ->and(resolve(HealthCheckAvailability::class)->percentages(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::today()))->toBe(['Redis' => 0.0]);
});
