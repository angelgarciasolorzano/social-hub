<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskRunsChart;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskRuntimeChart;
use App\Modules\Admin\Services\ScheduledTaskStatistics;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\App;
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
 * The data the chart draws for the task and the period.
 *
 * @param  class-string<ChartWidget>  $chart
 * @return array<string, mixed>
 */
function chartData(string $chart, MonitoredScheduledTask $monitoredScheduledTask, int $days): array
{
    $component = Livewire::test($chart, ['taskId' => $monitoredScheduledTask->id, 'days' => $days])->instance();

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

it('draws the duration of each finished run and leaves a gap on each day without any', function (): void {
    $monitoredScheduledTask = chartTask();

    foreach ([10 * 24 => 9.0, 3 * 24 => 2.0, 2 => 3.5, 1 => 1.25] as $hoursAgo => $runtime) {
        chartRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, $hoursAgo, ['runtime' => $runtime]);
    }

    chartRun(chartTask('horizon:snapshot'), MonitoredScheduledTaskLogItem::TYPE_FINISHED, 1, ['runtime' => 60.0]);

    $lastWeek = chartData(ScheduledTaskRuntimeChart::class, $monitoredScheduledTask, 7);
    $lastMonth = chartData(ScheduledTaskRuntimeChart::class, $monitoredScheduledTask, 30);

    expect(data_get($lastWeek, 'datasets.0.data'))->toBe([null, null, null, 2.0, null, null, 3.5, 1.25])
        ->and(data_get($lastWeek, 'labels'))->toBe(['Dec 4', 'Dec 5', 'Dec 6', 'Dec 7, 12:00', 'Dec 8', 'Dec 9', 'Dec 10, 10:00', 'Dec 10, 11:00'])
        ->and(data_get($lastWeek, 'datasets.0.spanGaps'))->toBeFalse()
        ->and(data_get($lastMonth, 'datasets.0.data'))->toHaveCount(31)->toContain(9.0);
});

it('writes the vertical axis and its title in the language of the panel', function (string $chart, string $titleKey, PreferredLocale $preferredLocale): void {
    /** @var class-string<ScheduledTaskRuntimeChart|ScheduledTaskRunsChart> $chart */
    App::setLocale($preferredLocale->value);
    $component = Livewire::test($chart, ['taskId' => chartTask()->id])->instance();
    $options = new ReflectionMethod($chart, 'getOptions')->invoke($component);

    expect(data_get($options, 'scales.y.title.text'))
        ->toBe(translatedTextIn($preferredLocale, 'admin/scheduled-tasks.detail.charts.'.$titleKey))
        ->and(data_get($options, 'locale'))->toBe($preferredLocale->value);
})->with([
    'duration' => [ScheduledTaskRuntimeChart::class, 'runtime.dataset'],
    'runs per day' => [ScheduledTaskRunsChart::class, 'runs.axis'],
])->with(PreferredLocale::cases());

it('draws the finished and failed runs of each day of the chosen period', function (int $days): void {
    $monitoredScheduledTask = chartTask();
    chartRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 1);
    chartRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 2);
    chartRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 10 * 24);

    $dailyRunCounts = resolve(ScheduledTaskStatistics::class)->dailyRunCounts($monitoredScheduledTask, $days);
    $chartData = chartData(ScheduledTaskRunsChart::class, $monitoredScheduledTask, $days);

    expect(data_get($chartData, 'datasets.0.label'))->toBe('Finished')
        ->and(data_get($chartData, 'datasets.0.data'))->toBe(array_column($dailyRunCounts, 'finished'))
        ->and(data_get($chartData, 'datasets.1.label'))->toBe('Failed')
        ->and(data_get($chartData, 'datasets.1.data'))->toBe(array_column($dailyRunCounts, 'failed'))
        ->and(data_get($chartData, 'labels'))->toHaveCount($days)
        ->and(data_get($chartData, 'labels.'.($days - 1)))->toBe('Dec 10');
})->with([
    'last 7 days' => [7],
    'last 30 days' => [30],
]);

it('draws the runs that never happened, also for a task that never ran', function (): void {
    $monitoredScheduledTask = chartTask();
    $monitoredScheduledTask->forceFill(['created_at' => CarbonImmutable::now()->subDays(2)])->save();

    $chartData = chartData(ScheduledTaskRunsChart::class, $monitoredScheduledTask, 7);

    expect(data_get($chartData, 'datasets.2.label'))->toBe('Did not run')
        ->and(data_get($chartData, 'datasets.2.data'))->toBe([0, 0, 0, 0, 0, 1, 1]);
});

it('draws empty charts for a task without runs, with the default period for any other one', function (string $chart): void {
    /** @var class-string<ScheduledTaskRuntimeChart|ScheduledTaskRunsChart> $chart */
    $monitoredScheduledTask = chartTask();
    chartRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 10 * 24, ['runtime' => 9.0]);

    expect(chartData($chart, $monitoredScheduledTask, 365))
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
