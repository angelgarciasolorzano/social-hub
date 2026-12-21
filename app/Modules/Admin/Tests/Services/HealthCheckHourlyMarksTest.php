<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\HealthCheckStatus;
use App\Modules\Admin\Services\HealthCheckHourlyMarks;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 12:30:00'));
    app()->setLocale('en');
});

/**
 * The marks of the last hours.
 *
 * @return array{rows: list<array{checkName: string, label: string, worstStatus: HealthCheckStatus, marks: list<array{date: string, result: array{label: string, icon: mixed, tone: string}, details: list<string>}>}>, healthyCount: int}
 */
function hourlyMarks(): array
{
    return resolve(HealthCheckHourlyMarks::class)->forLastHours();
}

/**
 * The result label of each mark of a row.
 *
 * @param  array{marks: list<array{result: array{label: string}}>}  $row
 * @return list<string>
 */
function hourlyMarkLabels(array $row): array
{
    return array_map(static fn (array $mark): string => $mark['result']['label'], $row['marks']);
}

it('marks the hour of a failure as failed and the others as they ran', function (): void {
    foreach (range(13, 0) as $hoursAgo) {
        storeHealthHistoryRun('Redis', 'ok', [], now()->subHours($hoursAgo)->toDateTimeString());
    }

    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-17 10:20:00');
    storeHealthHistoryRun('Redis', 'warning', [], '2026-12-17 10:40:00');

    $row = hourlyMarks()['rows'][0];
    $labels = hourlyMarkLabels($row);

    expect($row['marks'])->toHaveCount(HealthCheckHourlyMarks::HOURS)
        ->and($row['worstStatus'])->toBe(HealthCheckStatus::Failed)
        ->and($row['marks'][21])->toMatchArray(['date' => 'Dec 17, 10:00 – 11:00', 'details' => ['1 failed run', '1 run with a warning', '1 healthy run']])
        ->and($labels[21])->toBe('Failed')
        ->and($labels[20])->toBe('Healthy')
        ->and($labels[23])->toBe('Healthy')
        ->and($labels[0])->toBe('No data')
        ->and($row['marks'][0]['details'])->toBe(['No runs in this hour']);
});

it('counts a crashed run as a failure and leaves skipped runs out', function (): void {
    storeHealthHistoryRun('Backups', 'crashed', [], '2026-12-17 11:10:00');
    storeHealthHistoryRun('Backups', 'skipped', [], '2026-12-17 12:10:00');

    $labels = hourlyMarkLabels(hourlyMarks()['rows'][0]);

    expect($labels[22])->toBe('Failed')
        ->and($labels[23])->toBe('No data');
});

it('lists the checks with problems, the most serious first, and only counts the others', function (): void {
    storeHealthHistoryRun('Redis', 'warning', [], '2026-12-17 11:00:00');
    storeHealthHistoryRun('Backups', 'failed', [], '2026-12-17 11:00:00');
    storeHealthHistoryRun('Cache', 'ok', [], '2026-12-17 11:00:00');
    storeHealthHistoryRun('Queue', 'ok', [], '2026-12-17 11:00:00');
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-16 11:00:00');

    $hourlyMarks = hourlyMarks();

    expect(array_column($hourlyMarks['rows'], 'checkName'))->toBe(['Backups', 'Redis'])
        ->and($hourlyMarks['healthyCount'])->toBe(2);
});

it('has no rows without runs in the last hours', function (): void {
    expect(hourlyMarks())->toBe(['rows' => [], 'healthyCount' => 0]);
});

it('reads every check with the same number of queries', function (int $checkCount): void {
    foreach (array_slice(['Redis', 'Cache', 'Queue', 'Database', 'Backups', 'Horizon'], 0, $checkCount) as $checkName) {
        storeHealthHistoryRun($checkName, 'failed', [], '2026-12-17 11:00:00');
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    hourlyMarks();

    expect(DB::getQueryLog())->toHaveCount(1);
})->with([2, 6]);
