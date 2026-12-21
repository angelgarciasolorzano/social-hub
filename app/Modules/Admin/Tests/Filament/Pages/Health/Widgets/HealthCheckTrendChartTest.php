<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\HealthCheckDailySummaryFactory;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Health\Widgets\HealthCheckTrendChart;
use App\Modules\Admin\Models\HealthCheckDailySummary;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Carbon\CarbonImmutable;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The data the growth chart draws for the check and the filter.
 *
 * @return array<string, mixed>
 */
function healthTrendChartData(string $checkName, string $filter): array
{
    return healthTrendChartCall($checkName, $filter, 'getCachedData');
}

/**
 * What a protected method of the growth chart returns for the check and the filter.
 *
 * @return array<string, mixed>
 */
function healthTrendChartCall(string $checkName, string $filter, string $method): array
{
    $component = Livewire::test(HealthCheckTrendChart::class, ['checkName' => $checkName, 'filter' => $filter])->instance();

    throw_unless($component instanceof ChartWidget, LogicException::class, 'The chart must be mounted.');

    $chartData = new ReflectionMethod($component, $method)->invoke($component);

    throw_unless(is_array($chartData), LogicException::class, 'The chart must return its data.');

    /** @var array<string, mixed> $chartData */
    return $chartData;
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00', 'UTC'));
    config([
        'module.admin_monitoring.health.disk_warning_percentage' => 70,
        'module.admin_monitoring.health.disk_failure_percentage' => 90,
    ]);
});

it('draws a point a day over 30 days of summaries with the failure limit close to them, in a color of its own', function (): void {
    /** @var HealthCheckDailySummaryFactory $healthCheckDailySummaryFactory */
    $healthCheckDailySummaryFactory = HealthCheckDailySummary::factory();

    foreach (range(29, 1) as $daysAgo) {
        $healthCheckDailySummaryFactory
            ->forCheckOn('UsedDiskSpace', CarbonImmutable::today()->subDays($daysAgo))
            ->withMeasurement('disk_space_used_percentage', 80 - $daysAgo)
            ->createOne();
    }

    storeHealthHistoryRun('UsedDiskSpace', 'warning', ['disk_space_used_percentage' => 80], '2026-12-14 11:00:00');

    $chartData = healthTrendChartData('UsedDiskSpace', '30');

    expect(data_get($chartData, 'labels'))->toHaveCount(30)
        ->and(data_get($chartData, 'labels.0'))->toBe('Nov 15')
        ->and(data_get($chartData, 'labels.29'))->toBe('Dec 14')
        ->and(data_get($chartData, 'datasets'))->toHaveCount(2)
        ->and(data_get($chartData, 'datasets.0.label'))->toBe('Disk used')
        ->and(data_get($chartData, 'datasets.0.data.0'))->toEqual(51.0)
        ->and(data_get($chartData, 'datasets.0.data.29'))->toEqual(80.0)
        ->and(data_get($chartData, 'datasets.1.label'))->toBe('Failure limit')
        ->and(data_get($chartData, 'datasets.1.data'))->toBe(array_fill(0, 30, 90.0))
        ->and(data_get($chartData, 'datasets.1.borderDash'))->not->toBeEmpty()
        ->and(data_get($chartData, 'datasets.1.borderColor'))->not->toBe(data_get($chartData, 'datasets.0.borderColor'));
});

it('leaves a far limit out of the chart and says it in the description, with the unit on a fitted axis', function (): void {
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 19], '2026-12-14 09:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 21], '2026-12-14 10:00:00');

    $testable = Livewire::test(HealthCheckTrendChart::class, ['checkName' => 'UsedDiskSpace'])
        ->assertSeeText('The failure limit, 90 %, is far away and is not drawn.');

    expect(array_column((array) data_get(healthTrendChartData('UsedDiskSpace', '7'), 'datasets'), 'label'))->toBe(['Disk used'])
        ->and(healthTrendChartCall('UsedDiskSpace', '7', 'chartOptions'))->toMatchArray([
            'locale' => 'en',
            'scales' => ['y' => ['beginAtZero' => false, 'title' => ['display' => true, 'text' => '%']]],
        ]);

    $testable->assertOk();
});

it('shows the tooltip of every point of the time under the pointer, with the value and the share of its limit, without the limit lines', function (): void {
    storeHealthHistoryRun('UsedDiskSpace', 'warning', ['disk_space_used_percentage' => 72], '2026-12-14 10:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'warning', ['disk_space_used_percentage' => 81], '2026-12-14 11:00:00');

    $component = Livewire::test(HealthCheckTrendChart::class, ['checkName' => 'UsedDiskSpace'])->instance();
    throw_unless($component instanceof HealthCheckTrendChart, LogicException::class, 'The chart must be mounted.');
    $rawJs = new ReflectionMethod($component, 'getOptions')->invoke($component);
    throw_unless($rawJs instanceof RawJs, LogicException::class, 'The chart must return its options as JavaScript.');
    $chartData = healthTrendChartData('UsedDiskSpace', '7');

    expect(data_get($chartData, 'datasets.0.tooltipLabels'))->toBe(['Disk used: 72 % · 80 % of its failure limit', 'Disk used: 81 % · 90 % of its failure limit'])
        ->and(data_get($chartData, 'datasets.1.isLimit'))->toBeTrue()
        ->and(healthTrendChartCall('UsedDiskSpace', '7', 'chartOptions'))->toMatchArray(['interaction' => ['mode' => 'index', 'intersect' => false]])
        ->and((string) $rawJs)->toContain('! item.dataset.isLimit', 'context.dataset.tooltipLabels')
        ->and((string) $rawJs)->not->toContain('"');
});

it('writes only the value in the tooltip of a measurement without a failure limit', function (): void {
    storeHealthHistoryRun('Backups', 'ok', ['backup_count' => 4], '2026-12-14 11:00:00');

    expect(data_get(healthTrendChartData('Backups', '7'), 'datasets.0.tooltipLabels'))->toBe(['Backups stored: 4']);
});

it('cuts the line at an hour without a value', function (): void {
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 60], '2026-12-14 08:10:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 61], '2026-12-14 10:10:00');

    $chartData = healthTrendChartData('UsedDiskSpace', '7');

    expect(data_get($chartData, 'labels'))->toBe(['Dec 14, 08:00', 'Dec 14, 09:00', 'Dec 14, 10:00'])
        ->and(data_get($chartData, 'datasets.0.data'))->toEqual([60.0, null, 61.0])
        ->and(data_get($chartData, 'datasets.0.spanGaps'))->toBeFalse();
});

it('draws only the last 7 days by hour by default', function (): void {
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 40], '2026-12-01 09:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 60], '2026-12-14 09:10:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 62], '2026-12-14 09:40:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 61], '2026-12-14 10:10:00');

    $chartData = healthTrendChartData('UsedDiskSpace', 'not a period');

    expect(data_get($chartData, 'labels'))->toBe(['Dec 14, 09:00', 'Dec 14, 10:00'])
        ->and(data_get($chartData, 'datasets.0.data'))->toEqual([62.0, 61.0]);
});

it('keeps the limit of each table, drawing only those the table is close to', function (): void {
    storeHealthHistoryRun('DatabaseTableSize', 'ok', [
        'activity_log' => ['name' => 'activity_log', 'actualSize' => 120.5, 'maxSize' => 500],
        'health_check_result_history_items' => ['name' => 'health_check_result_history_items', 'actualSize' => 60, 'maxSize' => 100],
    ], '2026-12-14 11:00:00');

    $chartData = healthTrendChartData('DatabaseTableSize', '7');

    expect(array_column((array) data_get($chartData, 'datasets'), 'label'))->toBe([
        'Table activity_log',
        'Table health_check_result_history_items',
        'Failure limit · Table health_check_result_history_items',
    ])
        ->and(data_get($chartData, 'datasets.0.data'))->toEqual([120.5])
        ->and(data_get($chartData, 'datasets.2.data'))->toEqual([100.0]);

    Livewire::test(HealthCheckTrendChart::class, ['checkName' => 'DatabaseTableSize'])
        ->assertSeeText('The failure limits that are far away are not drawn.');
});

it('shows the empty state for a check that measures nothing or has no value in the period', function (string $checkName): void {
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 11:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 40], '2026-12-01 09:00:00');

    expect(healthTrendChartData($checkName, '7'))->toBeEmpty();

    Livewire::test(HealthCheckTrendChart::class, ['checkName' => $checkName])
        ->assertOk()
        ->assertSeeText('No values stored in this period.');
})->with(['Database', 'UsedDiskSpace', 'Redis']);

it('keeps the check locked and is hidden without the monitoring view', function (): void {
    expect(fn (): mixed => Livewire::test(HealthCheckTrendChart::class, ['checkName' => 'Database'])->set('checkName', 'UsedDiskSpace'))
        ->toThrow('Cannot update locked property: [checkName]');

    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin);

    expect(HealthCheckTrendChart::canView())->toBeFalse();
});
