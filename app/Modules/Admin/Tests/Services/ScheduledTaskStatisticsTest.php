<?php

declare(strict_types=1);

use App\Modules\Admin\Services\ScheduledTaskStatistics;
use Carbon\CarbonImmutable;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
});

function statisticsTask(string $name = 'activity-log:purge'): MonitoredScheduledTask
{
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => '30 3 * * *',
        'grace_time_in_minutes' => 5,
    ])->save();

    return $monitoredScheduledTask;
}

/**
 * Record a log item of the task the given hours ago.
 *
 * @param  array<string, mixed>  $meta
 */
function statisticsRun(MonitoredScheduledTask $monitoredScheduledTask, string $type, int $hoursAgo, array $meta = []): void
{
    $monitoredScheduledTaskLogItem = new MonitoredScheduledTaskLogItem;
    $monitoredScheduledTaskLogItem->forceFill([
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => $type,
        'meta' => $meta,
        'created_at' => CarbonImmutable::now()->subHours($hoursAgo),
    ])->save();
}

function scheduledTaskStatistics(): ScheduledTaskStatistics
{
    return resolve(ScheduledTaskStatistics::class);
}

it('counts the runs, failures and success rate of the period, manual runs included', function (): void {
    $monitoredScheduledTask = statisticsTask();

    foreach (range(1, 19) as $hoursAgo) {
        statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, $hoursAgo, $hoursAgo === 1 ? ['manual' => true] : []);
    }

    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 30, ['failure_message' => 'Disk full']);
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 8 * 24);

    $scheduledTaskPeriodStatisticsData = scheduledTaskStatistics()->forPeriod($monitoredScheduledTask, 7);
    $lastMonth = scheduledTaskStatistics()->forPeriod($monitoredScheduledTask, 30);

    expect([$scheduledTaskPeriodStatisticsData->days, $scheduledTaskPeriodStatisticsData->runs, $scheduledTaskPeriodStatisticsData->failures, $scheduledTaskPeriodStatisticsData->successRate])->toBe([7, 20, 1, 95.0])
        ->and([$lastMonth->runs, $lastMonth->failures])->toBe([21, 1])
        ->and($scheduledTaskPeriodStatisticsData->lastFailedAt)->toBe('2026-12-09T06:00:00+00:00')
        ->and($scheduledTaskPeriodStatisticsData->lastFailureMessage)->toBe('Disk full');
});

it('reads the average and slow-run duration and the memory of the finished runs only', function (): void {
    $monitoredScheduledTask = statisticsTask();

    foreach ([1.0, 2.0, 3.0, 4.0, 10.0] as $position => $runtime) {
        statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, $position + 1, [
            'runtime' => $runtime,
            'memory' => ($position + 1) * 1_000_000,
        ]);
    }

    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 10, ['runtime' => 500.0, 'memory' => 900_000_000]);

    $scheduledTaskPeriodStatisticsData = scheduledTaskStatistics()->forPeriod($monitoredScheduledTask, 7);

    expect($scheduledTaskPeriodStatisticsData->averageRuntimeInSeconds)->toBe(4.0)
        ->and($scheduledTaskPeriodStatisticsData->p95RuntimeInSeconds)->toBe(10.0)
        ->and($scheduledTaskPeriodStatisticsData->averageMemoryInBytes)->toBe(3_000_000)
        ->and($scheduledTaskPeriodStatisticsData->maxMemoryInBytes)->toBe(5_000_000);
});

it('does not count starts, skips or the runs of other tasks', function (): void {
    $monitoredScheduledTask = statisticsTask();
    $otherTask = statisticsTask('backup:monitor');
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_STARTING, 2);
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_SKIPPED, 3);
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 2, ['runtime' => 1.5]);
    statisticsRun($otherTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 2, ['failure_message' => 'Another task']);

    $scheduledTaskPeriodStatisticsData = scheduledTaskStatistics()->forPeriod($monitoredScheduledTask, 7);

    expect([$scheduledTaskPeriodStatisticsData->runs, $scheduledTaskPeriodStatisticsData->failures, $scheduledTaskPeriodStatisticsData->successRate])->toBe([1, 0, 100.0])
        ->and($scheduledTaskPeriodStatisticsData->lastFailureMessage)->toBeNull();
});

it('leaves every figure empty for a task without runs in the period', function (): void {
    $monitoredScheduledTask = statisticsTask();
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 9 * 24, ['runtime' => 2.0]);

    $scheduledTaskPeriodStatisticsData = scheduledTaskStatistics()->forPeriod($monitoredScheduledTask, 7);

    expect([$scheduledTaskPeriodStatisticsData->runs, $scheduledTaskPeriodStatisticsData->failures])->toBe([0, 0])
        ->and([
            $scheduledTaskPeriodStatisticsData->successRate,
            $scheduledTaskPeriodStatisticsData->averageRuntimeInSeconds,
            $scheduledTaskPeriodStatisticsData->p95RuntimeInSeconds,
            $scheduledTaskPeriodStatisticsData->averageMemoryInBytes,
            $scheduledTaskPeriodStatisticsData->maxMemoryInBytes,
            $scheduledTaskPeriodStatisticsData->lastFailedAt,
            $scheduledTaskPeriodStatisticsData->lastFailureMessage,
        ])->each->toBeNull();
});
