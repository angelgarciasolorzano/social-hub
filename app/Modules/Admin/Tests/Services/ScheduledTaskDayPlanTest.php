<?php

declare(strict_types=1);

use App\Modules\Admin\Data\ScheduledTaskDayPlanData;
use App\Modules\Admin\Enums\ScheduledTaskRunSlotStatus;
use App\Modules\Admin\Services\ScheduledTaskDayPlan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:30:00', 'UTC'));
});

function plannedTask(string $name, string $cronExpression): MonitoredScheduledTask
{
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => $cronExpression,
        'grace_time_in_minutes' => 5,
        'created_at' => now()->subMonth(),
    ])->save();

    return $monitoredScheduledTask;
}

/**
 * Record log items of the task today, each type with its time.
 *
 * @param  list<array{string, string}>  $logItems
 */
function plannedTaskHistory(MonitoredScheduledTask $monitoredScheduledTask, array $logItems): void
{
    foreach ($logItems as [$type, $time]) {
        MonitoredScheduledTaskLogItem::query()->create([
            'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
            'type' => $type,
            'meta' => [],
            'created_at' => CarbonImmutable::parse('2026-12-10 '.$time, 'UTC'),
        ]);
    }
}

function todayPlan(): ScheduledTaskDayPlanData
{
    return resolve(ScheduledTaskDayPlan::class)->today();
}

it('gives one mark per due time, with no status for what is still to come', function (): void {
    $monitoredScheduledTask = plannedTask('backup:monitor', '0 3,9,21 * * *');
    plannedTaskHistory($monitoredScheduledTask, [['starting', '03:00:01'], ['finished', '03:00:05']]);

    $scheduledTaskDayPlanData = todayPlan();

    expect($scheduledTaskDayPlanData->startsAt)->toBe('2026-12-10T00:00:00+00:00')
        ->and($scheduledTaskDayPlanData->endsAt)->toBe('2026-12-11T00:00:00+00:00')
        ->and($scheduledTaskDayPlanData->now)->toBe('2026-12-10T12:30:00+00:00')
        ->and($scheduledTaskDayPlanData->frequentTasks)
        ->toBeEmpty()
        ->and($scheduledTaskDayPlanData->tasks)->toBe([[
            'id' => $monitoredScheduledTask->id,
            'name' => 'backup:monitor',
            'marks' => [
                ['at' => '2026-12-10T03:00:00+00:00', 'status' => ScheduledTaskRunSlotStatus::Finished, 'runs' => null],
                ['at' => '2026-12-10T09:00:00+00:00', 'status' => ScheduledTaskRunSlotStatus::Missed, 'runs' => null],
                ['at' => '2026-12-10T21:00:00+00:00', 'status' => null, 'runs' => null],
            ],
        ]]);
});

it('orders the tasks by their first due time of the day', function (): void {
    plannedTask('activity-log:purge', '30 4 * * *');
    plannedTask('backup:run', '0 2 * * *');

    expect(array_column(todayPlan()->tasks, 'name'))->toBe(['backup:run', 'activity-log:purge']);
});

it('leaves out the tasks that are not due today or have an invalid schedule', function (): void {
    plannedTask('digest:weekly', '0 8 * * 1');
    plannedTask('broken', 'not a cron');

    $scheduledTaskDayPlanData = todayPlan();

    expect($scheduledTaskDayPlanData->tasks)
        ->toBeEmpty()
        ->and($scheduledTaskDayPlanData->frequentTasks)
        ->toBeEmpty();
});

it('groups by hour only the tasks due more than twelve times a day', function (): void {
    plannedTask('every-two-hours', '0 */2 * * *');
    plannedTask('every-minute', '* * * * *');
    plannedTask('hourly', '0 * * * *');
    plannedTask('office-hours', '*/5 8-9 * * *');

    $scheduledTaskDayPlanData = todayPlan();

    expect(array_column($scheduledTaskDayPlanData->tasks, 'name'))->toBe(['every-two-hours'])
        ->and($scheduledTaskDayPlanData->tasks[0]['marks'])->toHaveCount(12)
        ->and(array_map(static fn (array $task): int => count($task['marks']), array_column($scheduledTaskDayPlanData->frequentTasks, null, 'name')))
        ->toBe(['every-minute' => 24, 'hourly' => 24, 'office-hours' => 2]);
});

it('gives each hour of a frequent task the status of what happened in it', function (): void {
    $monitoredScheduledTask = plannedTask('every-minute', '* * * * *');
    plannedTaskHistory($monitoredScheduledTask, [
        ['starting', '00:00:00'], ['finished', '00:00:01'], ['starting', '00:01:00'], ['finished', '00:01:01'],
        ['starting', '01:00:00'], ['finished', '01:00:01'], ['starting', '01:01:00'], ['failed', '01:01:01'],
        ['skipped', '02:00:00'],
        ['starting', '04:00:00'],
        ['starting', '12:29:00'],
    ]);

    $marks = todayPlan()->frequentTasks[0]['marks'];

    expect(array_column(array_slice($marks, 0, 5), 'status'))->toBe([
        ScheduledTaskRunSlotStatus::Finished,
        ScheduledTaskRunSlotStatus::Failed,
        ScheduledTaskRunSlotStatus::Skipped,
        ScheduledTaskRunSlotStatus::Missed,
        ScheduledTaskRunSlotStatus::NoData,
    ])->and(array_column(array_slice($marks, 0, 4), 'runs'))->toBe([2, 2, 0, 0])
        ->and($marks[12]['status'])->toBe(ScheduledTaskRunSlotStatus::Running)
        ->and($marks[13]['status'])->toBeNull();
});

it('waits for the grace time of the hour that just began', function (): void {
    plannedTask('hourly', '0 * * * *');
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:03:00', 'UTC'));

    expect(todayPlan()->frequentTasks[0]['marks'][12]['status'])->toBe(ScheduledTaskRunSlotStatus::Pending);
});

it('reads the plan with the same number of queries whatever the number of tasks', function (): void {
    $queryCount = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        todayPlan();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    plannedTask('daily', '0 3 * * *');
    $fewTasksQueryCount = $queryCount();

    foreach (range(1, 5) as $taskNumber) {
        plannedTask('daily:'.$taskNumber, '0 3 * * *');
        plannedTask('every-minute:'.$taskNumber, '* * * * *');
    }

    expect($queryCount())->toBe($fewTasksQueryCount)->toBe(3);
});
