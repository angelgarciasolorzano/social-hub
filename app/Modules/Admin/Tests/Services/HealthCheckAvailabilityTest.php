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

/**
 * The days of the check between the two dates, each as its date, percentage and counts.
 *
 * @return list<array{string, float|null, array<string, int>}>
 */
function availabilityDays(string $checkName, string $firstDay, string $lastDay = '2026-12-14'): array
{
    return array_map(
        static fn (array $day): array => [$day['date']->toDateString(), $day['percentage'], $day['statusCounts']],
        resolve(HealthCheckAvailability::class)->days($checkName, CarbonImmutable::parse($firstDay), CarbonImmutable::parse($lastDay)),
    );
}

it('gives every day of the period with its runs per status, today from the history and the others from their summary', function (): void {
    storeAvailabilitySummary('Redis', '2026-12-12', ['ok' => 3, 'failed' => 1]);
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-12 09:00:00');
    storeAvailabilitySummary('Redis', '2026-12-14', ['ok' => 9]);
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-14 09:00:00');
    storeHealthHistoryRun('Redis', 'warning', [], '2026-12-14 10:00:00');
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-13 10:00:00');

    expect(availabilityDays('Redis', '2026-12-12'))->toBe([
        ['2026-12-12', 75.0, ['ok' => 3, 'failed' => 1]],
        ['2026-12-13', null, []],
        ['2026-12-14', 50.0, ['ok' => 1, 'warning' => 1]],
    ]);
});

it('gives no percentage to a day with only skipped runs', function (): void {
    storeHealthHistoryRun('Horizon', 'skipped', [], '2026-12-14 09:00:00');

    expect(availabilityDays('Horizon', '2026-12-14'))->toBe([['2026-12-14', null, ['skipped' => 1]]]);
});

it('gives 30 days for a 30 day period, the oldest first', function (): void {
    $days = availabilityDays('Redis', '2026-11-15');

    expect($days)->toHaveCount(30)
        ->and($days[0][0])->toBe('2026-11-15')
        ->and($days[29][0])->toBe('2026-12-14');
});
