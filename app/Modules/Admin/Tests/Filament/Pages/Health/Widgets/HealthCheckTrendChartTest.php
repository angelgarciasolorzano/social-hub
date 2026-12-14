<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\HealthCheckDailySummaryFactory;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Health\Widgets\HealthCheckTrendChart;
use App\Modules\Admin\Models\HealthCheckDailySummary;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Carbon\CarbonImmutable;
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
    $component = Livewire::test(HealthCheckTrendChart::class, ['checkName' => $checkName, 'filter' => $filter])->instance();

    throw_unless($component instanceof ChartWidget, LogicException::class, 'The chart must be mounted.');

    $chartData = new ReflectionMethod(ChartWidget::class, 'getCachedData')->invoke($component);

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

it('draws a point a day over 30 days of summaries with the failure limit', function (): void {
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
        ->and(data_get($chartData, 'datasets.1.borderDash'))->not->toBeEmpty();
});

it('draws only the last 7 days by hour by default', function (): void {
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 40], '2026-12-01 09:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 60], '2026-12-14 09:10:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 62], '2026-12-14 09:40:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 61], '2026-12-14 10:10:00');

    $chartData = healthTrendChartData('UsedDiskSpace', 'not a period');

    expect(data_get($chartData, 'labels'))->toBe(['Dec 14, 2026 09:00', 'Dec 14, 2026 10:00'])
        ->and(data_get($chartData, 'datasets.0.data'))->toEqual([62.0, 61.0]);
});

it('draws a line and a limit for each table of the table size check', function (): void {
    storeHealthHistoryRun('DatabaseTableSize', 'ok', [
        'activity_log' => ['name' => 'activity_log', 'actualSize' => 120.5, 'maxSize' => 500],
        'health_check_result_history_items' => ['name' => 'health_check_result_history_items', 'actualSize' => 40, 'maxSize' => 100],
    ], '2026-12-14 11:00:00');

    $chartData = healthTrendChartData('DatabaseTableSize', '7');

    expect(array_column((array) data_get($chartData, 'datasets'), 'label'))->toBe([
        'Table activity_log',
        'Table health_check_result_history_items',
        'Failure limit · Table activity_log',
        'Failure limit · Table health_check_result_history_items',
    ])
        ->and(data_get($chartData, 'datasets.0.data'))->toEqual([120.5])
        ->and(data_get($chartData, 'datasets.3.data'))->toEqual([100.0]);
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
