<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskRunsChart;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskRuntimeChart;
use App\Modules\Admin\Services\ScheduledTaskStatistics;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Livewire\Livewire;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;
use Tests\TestCase;

function chartTask(string $name = 'activity-log:purge'): MonitoredScheduledTask
{
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => '0 3 * * *',
        'grace_time_in_minutes' => 5,
    ])->save();

    return $monitoredScheduledTask;
}

/**
 * Record a run of the task the given hours ago.
 *
 * @param  array<string, mixed>  $meta
 */
function chartRun(MonitoredScheduledTask $monitoredScheduledTask, string $type, int $hoursAgo, array $meta = []): void
{
    $monitoredScheduledTaskLogItem = new MonitoredScheduledTaskLogItem;
    $monitoredScheduledTaskLogItem->forceFill([
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => $type,
        'meta' => $meta,
        'created_at' => CarbonImmutable::now()->subHours($hoursAgo),
    ])->save();
}

/**
 * The data the chart draws for the task and the filter.
 *
 * @param  class-string<ChartWidget>  $chart
 * @return array<string, mixed>
 */
function chartData(string $chart, MonitoredScheduledTask $monitoredScheduledTask, string $filter): array
{
    $component = Livewire::test($chart, ['taskId' => $monitoredScheduledTask->id, 'filter' => $filter])->instance();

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
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
});

it('draws the duration of each finished run of the chosen period', function (string $filter, int $days): void {
    $monitoredScheduledTask = chartTask();
    chartRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 2, ['runtime' => 3.5]);
    chartRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 1, ['runtime' => 1.25]);
    chartRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 10 * 24, ['runtime' => 9.0]);
    chartRun(chartTask('horizon:snapshot'), MonitoredScheduledTaskLogItem::TYPE_FINISHED, 1, ['runtime' => 60.0]);

    $runtimeSeries = resolve(ScheduledTaskStatistics::class)->runtimeSeries($monitoredScheduledTask, $days);
    $chartData = chartData(ScheduledTaskRuntimeChart::class, $monitoredScheduledTask, $filter);

    expect(data_get($chartData, 'datasets.0.data'))->toBe(array_column($runtimeSeries, 'seconds'))
        ->and(data_get($chartData, 'labels'))->toBe(array_map(
            static fn (array $point): string => CarbonImmutable::parse($point['at'])->translatedFormat('M j, Y H:i'),
            $runtimeSeries,
        ));
})->with([
    'last 7 days' => ['7', 7],
    'last 30 days' => ['30', 30],
]);

it('draws the finished and failed runs of each day of the chosen period', function (string $filter, int $days): void {
    $monitoredScheduledTask = chartTask();
    chartRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 1);
    chartRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 2);
    chartRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 10 * 24);

    $dailyRunCounts = resolve(ScheduledTaskStatistics::class)->dailyRunCounts($monitoredScheduledTask, $days);
    $chartData = chartData(ScheduledTaskRunsChart::class, $monitoredScheduledTask, $filter);

    expect(data_get($chartData, 'datasets.0.label'))->toBe('Finished')
        ->and(data_get($chartData, 'datasets.0.data'))->toBe(array_column($dailyRunCounts, 'finished'))
        ->and(data_get($chartData, 'datasets.1.label'))->toBe('Failed')
        ->and(data_get($chartData, 'datasets.1.data'))->toBe(array_column($dailyRunCounts, 'failed'))
        ->and(data_get($chartData, 'labels'))->toHaveCount($days)
        ->and(data_get($chartData, 'labels.'.($days - 1)))->toBe('Dec 10');
})->with([
    'last 7 days' => ['7', 7],
    'last 30 days' => ['30', 30],
]);

it('draws empty charts for a task without runs, with the default period for any other filter', function (string $chart): void {
    /** @var class-string<ScheduledTaskRuntimeChart|ScheduledTaskRunsChart> $chart */
    $monitoredScheduledTask = chartTask();
    chartRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 10 * 24, ['runtime' => 9.0]);

    expect(chartData($chart, $monitoredScheduledTask, '365'))
        ->toBeEmpty();

    Livewire::test($chart, ['taskId' => $monitoredScheduledTask->id])
        ->assertOk()
        ->assertSeeText('No runs in the period');
})->with([
    'duration' => [ScheduledTaskRuntimeChart::class],
    'runs per day' => [ScheduledTaskRunsChart::class],
]);

it('hides the charts from administrators without the monitoring view', function (string $chart): void {
    /** @var class-string<ScheduledTaskRuntimeChart|ScheduledTaskRunsChart> $chart */
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin);

    expect($chart::canView())->toBeFalse();

    Livewire::test($chart, ['taskId' => chartTask()->id])->assertForbidden();
})->with([
    'duration' => [ScheduledTaskRuntimeChart::class],
    'runs per day' => [ScheduledTaskRunsChart::class],
]);
