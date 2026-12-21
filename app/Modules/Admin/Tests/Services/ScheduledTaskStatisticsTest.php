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

it('counts the finished and failed runs of each day, the days without runs included', function (): void {
    $monitoredScheduledTask = statisticsTask();
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 1);
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 2);
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 3);
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_SKIPPED, 4);
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 3 * 24);
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 8 * 24);

    expect(scheduledTaskStatistics()->dailyRunCounts($monitoredScheduledTask, 7))->toBe([
        ['date' => '2026-12-04', 'finished' => 0, 'failed' => 0, 'missed' => 0],
        ['date' => '2026-12-05', 'finished' => 0, 'failed' => 0, 'missed' => 0],
        ['date' => '2026-12-06', 'finished' => 0, 'failed' => 0, 'missed' => 0],
        ['date' => '2026-12-07', 'finished' => 0, 'failed' => 1, 'missed' => 0],
        ['date' => '2026-12-08', 'finished' => 0, 'failed' => 0, 'missed' => 0],
        ['date' => '2026-12-09', 'finished' => 0, 'failed' => 0, 'missed' => 0],
        ['date' => '2026-12-10', 'finished' => 2, 'failed' => 1, 'missed' => 0],
    ]);
});

it('counts apart the times the task was due and never ran, without changing the success rate', function (): void {
    $monitoredScheduledTask = statisticsTask();
    $monitoredScheduledTask->forceFill(['created_at' => CarbonImmutable::parse('2026-12-05 12:00:00', 'UTC')])->save();
    $minutesAfterDue = static fn (string $day, int $minutes): CarbonImmutable => CarbonImmutable::parse("{$day} 03:30:00", 'UTC')->addMinutes($minutes);

    foreach ([
        [MonitoredScheduledTaskLogItem::TYPE_STARTING, $minutesAfterDue('2026-12-06', 0)],
        [MonitoredScheduledTaskLogItem::TYPE_FINISHED, $minutesAfterDue('2026-12-06', 1)],
        [MonitoredScheduledTaskLogItem::TYPE_SKIPPED, $minutesAfterDue('2026-12-08', 0)],
    ] as [$type, $createdAt]) {
        MonitoredScheduledTaskLogItem::query()->create(['monitored_scheduled_task_id' => $monitoredScheduledTask->id, 'type' => $type, 'meta' => [], 'created_at' => $createdAt]);
    }

    $scheduledTaskPeriodStatisticsData = scheduledTaskStatistics()->forPeriod($monitoredScheduledTask, 7);

    expect([$scheduledTaskPeriodStatisticsData->runs, $scheduledTaskPeriodStatisticsData->missed, $scheduledTaskPeriodStatisticsData->successRate])->toBe([1, 3, 100.0])
        ->and(array_column(scheduledTaskStatistics()->dailyRunCounts($monitoredScheduledTask, 7), 'missed', 'date'))->toBe([
            '2026-12-04' => 0,
            '2026-12-05' => 0,
            '2026-12-06' => 0,
            '2026-12-07' => 1,
            '2026-12-08' => 0,
            '2026-12-09' => 1,
            '2026-12-10' => 1,
        ]);
});

it('lists the duration of each finished run of the period, oldest first', function (): void {
    $monitoredScheduledTask = statisticsTask();
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 2, ['runtime' => 3.5]);
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 1, ['runtime' => 1.25]);
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 1, ['runtime' => 90.0]);
    statisticsRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 8 * 24, ['runtime' => 7.0]);

    expect(scheduledTaskStatistics()->runtimeSeries($monitoredScheduledTask, 7))->toBe([
        ['at' => '2026-12-10T10:00:00+00:00', 'seconds' => 3.5],
        ['at' => '2026-12-10T11:00:00+00:00', 'seconds' => 1.25],
    ]);
});

it('keeps at most the maximum number of duration points, the first and the latest among them', function (): void {
    $monitoredScheduledTask = statisticsTask('horizon:snapshot');
    $startedAt = CarbonImmutable::now()->subDays(6);

    MonitoredScheduledTaskLogItem::query()->insert(array_map(
        static fn (int $position): array => [
            'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
            'type' => MonitoredScheduledTaskLogItem::TYPE_FINISHED,
            'meta' => json_encode(['runtime' => $position / 10], JSON_THROW_ON_ERROR),
            'created_at' => $startedAt->addMinutes($position * 4),
            'updated_at' => $startedAt->addMinutes($position * 4),
        ],
        range(0, 1999),
    ));

    $runtimeSeries = scheduledTaskStatistics()->runtimeSeries($monitoredScheduledTask, 7);

    expect($runtimeSeries)->toHaveCount(ScheduledTaskStatistics::MAX_RUNTIME_POINTS)
        ->and($runtimeSeries[0]['seconds'])->toBe(0.0)
        ->and($runtimeSeries[ScheduledTaskStatistics::MAX_RUNTIME_POINTS - 1]['seconds'])->toBe(199.9)
        ->and(array_column($runtimeSeries, 'at'))->toBe(collect($runtimeSeries)->pluck('at')->sort()->values()->all());
});
