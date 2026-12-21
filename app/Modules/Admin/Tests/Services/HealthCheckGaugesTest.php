<?php

declare(strict_types=1);

use App\Modules\Admin\Services\HealthCheckGauges;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:30:00'));
    app()->setLocale('es');
    config([
        'module.admin_monitoring.health.disk_warning_percentage' => 70,
        'module.admin_monitoring.health.disk_failure_percentage' => 90,
        'module.admin_monitoring.health.database_size_failure_gb' => 5.0,
        'module.admin_monitoring.health.backup_max_age_hours' => 26,
    ]);
});

/**
 * Store one run a day of the disk check, the last one today, with the given used percentages.
 *
 * @param  list<int|float>  $percentages
 */
function storeDailyDiskRuns(array $percentages): void
{
    foreach (array_reverse($percentages) as $daysAgo => $percentage) {
        storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => $percentage], CarbonImmutable::parse('2026-12-14 12:00:00')->subDays($daysAgo)->toDateTimeString());
    }
}

/**
 * The meta the table size check stores for a table.
 *
 * @return array{name: string, actualSize: float, maxSize: int}
 */
function tableSizeMeta(string $tableName, float $actualSize, int $maximumSize): array
{
    return ['name' => $tableName, 'actualSize' => $actualSize, 'maxSize' => $maximumSize];
}

it('gives the value, the limits and their texts in the panel language', function (): void {
    storeDailyDiskRuns([18.5]);

    expect(resolve(HealthCheckGauges::class)->forCheck('UsedDiskSpace'))->toBe([[
        'key' => 'disk_space_used_percentage',
        'label' => 'Disco usado',
        'current' => ['number' => 18.5, 'text' => '18,5 %'],
        'limit' => ['number' => 90.0, 'text' => '90 %'],
        'warning' => ['number' => 70.0, 'text' => '70 %', 'label' => 'Advertencia'],
        'projection' => null,
        'tone' => 'success',
    ]]);
});

it('colors the gauge from the limit it reached', function (int $percentage, string $tone): void {
    storeDailyDiskRuns([$percentage]);

    expect(resolve(HealthCheckGauges::class)->forCheck('UsedDiskSpace')[0]['tone'])->toBe($tone);
})->with([
    'below both' => [69, 'success'],
    'at the warning' => [70, 'warning'],
    'at the failure' => [90, 'danger'],
]);

it('warns about the projection only when the limit is 30 days away or closer', function (array $percentages, ?array $projection): void {
    /** @var list<int|float> $percentages */
    storeDailyDiskRuns($percentages);

    expect(resolve(HealthCheckGauges::class)->forCheck('UsedDiskSpace')[0]['projection'])->toBe($projection);
})->with([
    '12 days' => [[76, 77, 78], ['text' => 'Llega al límite en 12 días', 'tone' => 'warning']],
    '30 days' => [[58, 59, 60], ['text' => 'Llega al límite en 30 días', 'tone' => 'warning']],
    '31 days' => [[57, 58, 59], ['text' => 'Llega al límite en 31 días', 'tone' => 'gray']],
    '365 days' => [[44.125, 44.25, 44.375], ['text' => 'Llega al límite en 365 días', 'tone' => 'gray']],
    'over a year' => [[29.96, 29.98, 30], ['text' => 'Más de un año para llegar al límite', 'tone' => 'gray']],
    'already there' => [[89, 90, 91], ['text' => 'Ya está en el límite', 'tone' => 'danger']],
    'no growth' => [[60, 60, 60], null],
    'too few days' => [[59, 60], null],
]);

it('gives one gauge per table, the closest to its limit first, and reads the history once for all', function (): void {
    storeHealthHistoryRun('DatabaseTableSize', 'ok', [
        'likes' => tableSizeMeta('likes', 10.0, 100),
        'activity_log' => tableSizeMeta('activity_log', 450.0, 500),
        'jobs' => tableSizeMeta('jobs', 60.0, 200),
    ], '2026-12-14 12:00:00');
    $healthCheckGauges = resolve(HealthCheckGauges::class);
    DB::enableQueryLog();

    $gauges = $healthCheckGauges->forCheck('DatabaseTableSize');

    // The latest run, the daily summaries and the recent history.
    expect(DB::getQueryLog())->toHaveCount(3)
        ->and(array_column($gauges, 'label'))->toBe(['Tabla activity_log', 'Tabla jobs', 'Tabla likes']);
});

it('leaves a measurement without a limit last, in gray', function (): void {
    storeHealthHistoryRun('Backups', 'ok', ['backup_count' => 7, 'newest_backup_age_hours' => 3.5], '2026-12-14 12:00:00');

    $gauges = resolve(HealthCheckGauges::class)->forCheck('Backups');

    expect(array_column($gauges, 'key'))->toBe(['newest_backup_age_hours', 'backup_count'])
        ->and($gauges[1]['limit'])->toBeNull()
        ->and($gauges[1]['projection'])->toBeNull()
        ->and($gauges[1]['tone'])->toBe('gray');
});

it('gives no gauges to a check that measures nothing or has not run', function (): void {
    storeHealthHistoryRun('Database', 'ok', ['connection_name' => 'mysql'], '2026-12-14 12:00:00');

    expect(resolve(HealthCheckGauges::class)->forCheck('Database'))
        ->toBeEmpty()
        ->and(resolve(HealthCheckGauges::class)->forCheck('UsedDiskSpace'))
        ->toBeEmpty();
});
