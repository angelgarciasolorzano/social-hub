<?php

declare(strict_types=1);

use App\Modules\Admin\Data\HealthCheckMeasurementData;
use App\Modules\Admin\Database\Factories\HealthCheckDailySummaryFactory;
use App\Modules\Admin\Models\HealthCheckDailySummary;
use App\Modules\Admin\Services\HealthCheckTrends;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:30:00'));
});

/**
 * A disk measurement at the given value, with the usual limits.
 */
function diskMeasurementAt(float $value, ?float $failureAt = 90.0): HealthCheckMeasurementData
{
    return new HealthCheckMeasurementData('disk_space_used_percentage', 'label', null, $value, HealthCheckMeasurementData::UNIT_PERCENT, 70.0, $failureAt);
}

/**
 * One point per day, ending today, with the given values.
 *
 * @param  list<float>  $values
 * @return list<array{at: CarbonImmutable, value: float}>
 */
function dailyTrendPoints(array $values): array
{
    $count = \count($values);

    return array_map(
        static fn (int $index, float $value): array => ['at' => CarbonImmutable::today()->subDays($count - 1 - $index), 'value' => $value],
        array_keys($values),
        $values,
    );
}

it('gives the highest value of each hour from the history for up to 7 days', function (): void {
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 60], '2026-12-14 10:05:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 64], '2026-12-14 10:40:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 61], '2026-12-14 11:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 99], '2026-12-07 12:00:00');
    storeHealthHistoryRun('RedisMemoryUsage', 'ok', ['memory_usage' => 100], '2026-12-14 11:00:00');

    $series = resolve(HealthCheckTrends::class)->series('UsedDiskSpace', 7);

    expect(array_keys($series))->toBe(['disk_space_used_percentage'])
        ->and(array_map(static fn (array $point): array => [$point['at']->toDateTimeString(), $point['value']], $series['disk_space_used_percentage']))
        ->toBe([['2026-12-14 10:00:00', 64.0], ['2026-12-14 11:00:00', 61.0]]);
});

it('gives one point per day over 30 days, reading the days the history holds from it', function (): void {
    /** @var HealthCheckDailySummaryFactory $healthCheckDailySummaryFactory */
    $healthCheckDailySummaryFactory = HealthCheckDailySummary::factory();

    foreach (range(1, 30) as $daysAgo) {
        $healthCheckDailySummaryFactory->forCheckOn('UsedDiskSpace', CarbonImmutable::today()->subDays($daysAgo))
            ->withMeasurement('disk_space_used_percentage', 50.0)
            ->createOne();
    }

    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 55], '2026-12-13 09:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 57], '2026-12-14 09:00:00');

    $points = resolve(HealthCheckTrends::class)->series('UsedDiskSpace', 30)['disk_space_used_percentage'];
    $valuesByDay = array_combine(
        array_map(static fn (array $point): string => $point['at']->toDateString(), $points),
        array_column($points, 'value'),
    );

    expect($points)->toHaveCount(30)
        ->and(array_key_first($valuesByDay))->toBe('2026-11-15')
        ->and($valuesByDay['2026-12-12'])->toBe(50.0)
        ->and($valuesByDay['2026-12-13'])->toBe(55.0)
        ->and($valuesByDay['2026-12-14'])->toBe(57.0);
});

it('projects in how many days a growing measurement reaches its failure limit', function (): void {
    $points = dailyTrendPoints([70.0, 71.0, 72.0, 73.0, 74.0, 75.0, 76.0, 77.0, 78.0]);

    expect(resolve(HealthCheckTrends::class)->projection(diskMeasurementAt(78.0), $points))->toBe(12);
});

it('projects zero days for a measurement already at its limit', function (): void {
    expect(resolve(HealthCheckTrends::class)->projection(diskMeasurementAt(91.0), dailyTrendPoints([85.0, 88.0, 91.0])))->toBe(0);
});

it('projects nothing without enough days, growth or a failure limit', function (array $values, ?float $failureAt): void {
    /** @var list<float> $values */
    expect(resolve(HealthCheckTrends::class)->projection(diskMeasurementAt(60.0, $failureAt), dailyTrendPoints($values)))->toBeNull();
})->with([
    'two days' => [[50.0, 60.0], 90.0],
    'flat' => [[60.0, 60.0, 60.0, 60.0], 90.0],
    'shrinking' => [[70.0, 65.0, 60.0], 90.0],
    'no failure limit' => [[50.0, 55.0, 60.0], null],
]);

it('gives no series for a check without measurements or history', function (): void {
    storeHealthHistoryRun('Database', 'ok', ['connection_name' => 'mysql'], '2026-12-14 11:00:00');

    expect(resolve(HealthCheckTrends::class)->series('Database', 7))
        ->toBeEmpty()
        ->and(resolve(HealthCheckTrends::class)->series('UsedDiskSpace', 30))
        ->toBeEmpty();
});
