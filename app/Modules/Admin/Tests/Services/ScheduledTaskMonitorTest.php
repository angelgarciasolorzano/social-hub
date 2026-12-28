<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\ScheduledTaskFrequency;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 04:00:00', 'UTC'));
});

/**
 * Register a monitored task, by default a daily task at 03:30 registered a week ago.
 *
 * @param  array<model-property<MonitoredScheduledTask>, mixed>  $attributes
 */
function monitoredTask(array $attributes = []): MonitoredScheduledTask
{
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => 'activity-log:purge',
        'type' => 'command',
        'cron_expression' => '30 3 * * *',
        'grace_time_in_minutes' => 5,
        'created_at' => now()->subWeek(),
        ...$attributes,
    ])->save();

    return $monitoredScheduledTask;
}

/**
 * Record a log item of the task at the given time.
 *
 * @param  array<string, mixed>  $meta
 */
function monitoredTaskLogItem(MonitoredScheduledTask $monitoredScheduledTask, string $type, string $createdAt, array $meta = []): MonitoredScheduledTaskLogItem
{
    return MonitoredScheduledTaskLogItem::query()->create([
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => $type,
        'meta' => $meta,
        'created_at' => CarbonImmutable::parse($createdAt, 'UTC'),
    ]);
}

function scheduledTaskMonitor(): ScheduledTaskMonitor
{
    return resolve(ScheduledTaskMonitor::class);
}

it('tells how often a task is due from its schedule', function (string $cronExpression, ?ScheduledTaskFrequency $scheduledTaskFrequency): void {
    expect(scheduledTaskMonitor()->frequency(monitoredTask(['cron_expression' => $cronExpression])))->toBe($scheduledTaskFrequency);
})->with([
    'every five minutes' => ['*/5 * * * *', ScheduledTaskFrequency::SeveralTimesADay],
    'twice a day' => ['0 2,14 * * *', ScheduledTaskFrequency::SeveralTimesADay],
    'daily, due at this very minute' => ['0 4 * * *', ScheduledTaskFrequency::Daily],
    'working days' => ['0 3 * * 1-5', ScheduledTaskFrequency::LessThanDaily],
    'weekly' => ['0 8 * * 1', ScheduledTaskFrequency::LessThanDaily],
    'once a year' => ['0 0 1 1 *', ScheduledTaskFrequency::LessThanDaily],
    'not valid' => ['not a schedule', null],
]);

it('marks a task as late once its due run and grace time are over without a start', function (): void {
    $monitoredScheduledTask = monitoredTask([
        'last_started_at' => now()->subDay()->setTime(3, 30),
        'last_finished_at' => now()->subDay()->setTime(3, 30, 5),
    ]);

    expect(scheduledTaskMonitor()->isLate($monitoredScheduledTask))->toBeTrue()
        ->and(scheduledTaskMonitor()->status($monitoredScheduledTask))->toBe(ScheduledTaskMonitor::STATUS_LATE);
});

it('keeps the previous status of a task while its due run is within the grace time', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 03:33:00', 'UTC'));

    $monitoredScheduledTask = monitoredTask([
        'last_started_at' => now()->subDay()->setTime(3, 30),
        'last_finished_at' => now()->subDay()->setTime(3, 30, 5),
    ]);

    expect(scheduledTaskMonitor()->isLate($monitoredScheduledTask))->toBeFalse()
        ->and(scheduledTaskMonitor()->status($monitoredScheduledTask))->toBe(ScheduledTaskMonitor::STATUS_FINISHED);
});

it('does not mark as late a task registered after its last due run', function (): void {
    $monitoredScheduledTask = monitoredTask(['created_at' => now()->subMinutes(10)]);

    expect(scheduledTaskMonitor()->isLate($monitoredScheduledTask))->toBeFalse()
        ->and(scheduledTaskMonitor()->status($monitoredScheduledTask))->toBe(ScheduledTaskMonitor::STATUS_NEVER_RAN);
});

it('marks as late a task that never ran although it was due after it was registered', function (): void {
    expect(scheduledTaskMonitor()->status(monitoredTask()))->toBe(ScheduledTaskMonitor::STATUS_LATE);
});

it('does not mark as late a task the scheduler skipped at its due run', function (): void {
    $monitoredScheduledTask = monitoredTask([
        'last_started_at' => now()->subDays(2)->setTime(3, 30),
        'last_finished_at' => now()->subDays(2)->setTime(3, 30, 5),
        'last_skipped_at' => now()->setTime(3, 30),
    ]);

    expect(scheduledTaskMonitor()->status($monitoredScheduledTask))->toBe(ScheduledTaskMonitor::STATUS_SKIPPED);
});

it('works out the status from the last start and the last result', function (array $times, string $expectedStatus): void {
    $attributes = [];

    foreach ($times as $column => $time) {
        if (\is_string($time)) {
            $attributes[(string) $column] = CarbonImmutable::parse($time, 'UTC');
        }
    }

    $monitoredScheduledTask = monitoredTask($attributes);

    expect(scheduledTaskMonitor()->status($monitoredScheduledTask))->toBe($expectedStatus);
})->with([
    'running' => [['last_started_at' => '2026-12-10 03:59:00', 'last_finished_at' => '2026-12-10 03:30:05'], ScheduledTaskMonitor::STATUS_RUNNING],
    'failed' => [['last_started_at' => '2026-12-10 03:30:00', 'last_failed_at' => '2026-12-10 03:30:02'], ScheduledTaskMonitor::STATUS_FAILED],
    'finished after a failure' => [['last_started_at' => '2026-12-10 03:30:00', 'last_failed_at' => '2026-12-09 03:30:02', 'last_finished_at' => '2026-12-10 03:30:04'], ScheduledTaskMonitor::STATUS_FINISHED],
]);

it('works out the next and the last due run in the application time', function (): void {
    $monitoredScheduledTask = monitoredTask();

    expect(scheduledTaskMonitor()->nextRunAt($monitoredScheduledTask)?->toDateTimeString())->toBe('2026-12-11 03:30:00')
        ->and(scheduledTaskMonitor()->previousDueAt($monitoredScheduledTask)?->toDateTimeString())->toBe('2026-12-10 03:30:00');
});

it('lists the next five runs of the task, soonest first, the first one being its next run', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
    $monitoredScheduledTask = monitoredTask(['cron_expression' => '0 3 * * *']);

    $nextRuns = array_map(
        static fn (CarbonImmutable $nextRunAt): string => $nextRunAt->toDateTimeString(),
        scheduledTaskMonitor()->nextRunsAt($monitoredScheduledTask),
    );

    expect($nextRuns)->toBe([
        '2026-12-11 03:00:00',
        '2026-12-12 03:00:00',
        '2026-12-13 03:00:00',
        '2026-12-14 03:00:00',
        '2026-12-15 03:00:00',
    ])
        ->and(scheduledTaskMonitor()->nextRunAt($monitoredScheduledTask)?->toDateTimeString())->toBe($nextRuns[0]);
});

it('reads the next runs in the task timezone and returns them in the application time', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
    $monitoredScheduledTask = monitoredTask(['cron_expression' => '0 3 * * *', 'timezone' => 'America/Mexico_City']);

    $nextRuns = scheduledTaskMonitor()->nextRunsAt($monitoredScheduledTask, 2);

    expect(array_map(static fn (CarbonImmutable $nextRunAt): string => $nextRunAt->toDateTimeString(), $nextRuns))
        ->toBe(['2026-12-11 09:00:00', '2026-12-12 09:00:00'])
        ->and($nextRuns[0]->timezoneName)->toBe('UTC');
});

it('leaves out the due runs of a task with an invalid cron expression', function (): void {
    $monitoredScheduledTask = monitoredTask(['cron_expression' => 'not a cron expression']);

    expect(scheduledTaskMonitor()->nextRunAt($monitoredScheduledTask))->toBeNull()
        ->and(scheduledTaskMonitor()->nextRunsAt($monitoredScheduledTask))
        ->toBeEmpty()
        ->and(scheduledTaskMonitor()->isLate($monitoredScheduledTask))->toBeFalse();
});

it('reads the duration of the last finished run of each task', function (): void {
    $monitoredScheduledTask = monitoredTask();
    $snapshot = monitoredTask(['name' => 'horizon:snapshot', 'cron_expression' => '*/5 * * * *']);
    $neverFinished = monitoredTask(['name' => 'backup:monitor']);
    monitoredTaskLogItem($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-09 03:30:05', ['runtime' => 4.2]);
    monitoredTaskLogItem($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-10 03:30:02', ['runtime' => 1.5]);
    monitoredTaskLogItem($snapshot, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-10 03:55:01', ['runtime' => 0.3]);

    expect(scheduledTaskMonitor()->lastRuntimesInSeconds([$monitoredScheduledTask, $snapshot, $neverFinished]))
        ->toBe([$monitoredScheduledTask->id => 1.5, $snapshot->id => 0.3])
        ->and(scheduledTaskMonitor()->lastRuntimeInSeconds($neverFinished))->toBeNull();
});

it('lists the recent runs with the run in progress first and without the starts of ended runs', function (): void {
    $monitoredScheduledTask = monitoredTask();
    $otherTask = monitoredTask(['name' => 'backup:monitor']);
    monitoredTaskLogItem($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_STARTING, '2026-12-09 03:30:00');
    $monitoredScheduledTaskLogItem = monitoredTaskLogItem($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-09 03:30:05');
    monitoredTaskLogItem($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_STARTING, '2026-12-10 03:30:00');
    $failed = monitoredTaskLogItem($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, '2026-12-10 03:30:02');
    $running = monitoredTaskLogItem($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_STARTING, '2026-12-10 03:59:00');
    monitoredTaskLogItem($otherTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-10 03:59:30');

    expect(scheduledTaskMonitor()->recentRuns($monitoredScheduledTask)->modelKeys())
        ->toBe([$running->id, $failed->id, $monitoredScheduledTaskLogItem->id])
        ->and(scheduledTaskMonitor()->recentRuns($monitoredScheduledTask, 1)->modelKeys())->toBe([$running->id]);
});

it('only lets the panel run the tasks that change no data', function (string $name, bool $expectedSafe): void {
    expect(scheduledTaskMonitor()->isSafeToRun(monitoredTask(['name' => $name])))->toBe($expectedSafe);
})->with([
    'horizon snapshot' => ['horizon:snapshot', true],
    'backup monitor' => ['backup:monitor', true],
    'activity log purge' => ['activity-log:purge', false],
    'database backup' => ['database-backup', false],
]);

it('sums up the runs, failures, late tasks and the next task', function (): void {
    $monitoredScheduledTask = monitoredTask([
        'last_started_at' => now()->subDay()->setTime(3, 30),
        'last_finished_at' => now()->subDay()->setTime(3, 30, 5),
    ]);
    $snapshot = monitoredTask([
        'name' => 'horizon:snapshot',
        'cron_expression' => '*/5 * * * *',
        'last_started_at' => now()->setTime(4, 0),
        'last_finished_at' => now()->setTime(4, 0, 1),
    ]);
    monitoredTask(['name' => 'backup:monitor', 'cron_expression' => '30 4 * * *', 'created_at' => now()->subMinutes(10)]);
    monitoredTaskLogItem($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-09 03:30:05');
    monitoredTaskLogItem($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, '2026-12-05 03:30:05');
    monitoredTaskLogItem($snapshot, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-10 03:55:01');
    monitoredTaskLogItem($snapshot, MonitoredScheduledTaskLogItem::TYPE_FAILED, '2026-12-10 03:50:01');
    monitoredTaskLogItem($snapshot, MonitoredScheduledTaskLogItem::TYPE_STARTING, '2026-12-10 03:55:00');
    monitoredTaskLogItem($snapshot, MonitoredScheduledTaskLogItem::TYPE_FAILED, '2026-11-20 03:50:01');

    $summary = scheduledTaskMonitor()->summary();

    expect($summary->monitoredCount)->toBe(3)
        ->and($summary->statusCounts[ScheduledTaskMonitor::STATUS_NEVER_RAN])->toBe(1)
        ->and($summary->runsInLastDay)->toBe(2)
        ->and($summary->runsTrend)->toBe([0.0, 1.0, 0.0, 0.0, 0.0, 1.0, 2.0])
        ->and($summary->failuresInLastWeek)->toBe(2)
        ->and($summary->runsInLastWeek)->toBe(4)
        ->and($summary->failuresTrend)->toBe([0.0, 1.0, 0.0, 0.0, 0.0, 0.0, 1.0])
        ->and($summary->statusCounts[ScheduledTaskMonitor::STATUS_LATE])->toBe(1)
        ->and($summary->nextRun)->toBe(['taskId' => $snapshot->id, 'taskName' => 'horizon:snapshot', 'at' => '2026-12-10T04:05:00+00:00'])
        ->and($summary->lastFailure)->toBe(['taskId' => $snapshot->id, 'taskName' => 'horizon:snapshot', 'at' => '2026-12-10T03:50:01+00:00']);
});

it('counts every task in exactly one status, with the problems first', function (): void {
    $finishedRun = ['last_started_at' => now()->setTime(3, 30), 'last_finished_at' => now()->setTime(3, 30, 5)];
    monitoredTask($finishedRun);
    monitoredTask(['name' => 'model:prune', ...$finishedRun]);
    monitoredTask(['name' => 'backup:run', 'last_started_at' => now()->setTime(3, 30), 'last_failed_at' => now()->setTime(3, 30, 5)]);
    monitoredTask(['name' => 'backup:clean', 'last_started_at' => now()->subDay()->setTime(3, 30), 'last_finished_at' => now()->subDay()->setTime(3, 30, 5)]);
    monitoredTask(['name' => 'backup:monitor', 'last_started_at' => now()->setTime(3, 30)]);
    monitoredTask(['name' => 'queue:prune', 'created_at' => now()->subMinutes(10)]);

    $summary = scheduledTaskMonitor()->summary();

    expect($summary->statusCounts)->toBe([
        ScheduledTaskMonitor::STATUS_FAILED => 1,
        ScheduledTaskMonitor::STATUS_LATE => 1,
        ScheduledTaskMonitor::STATUS_RUNNING => 1,
        ScheduledTaskMonitor::STATUS_SKIPPED => 0,
        ScheduledTaskMonitor::STATUS_FINISHED => 2,
        ScheduledTaskMonitor::STATUS_NEVER_RAN => 1,
    ])->and(array_sum($summary->statusCounts))->toBe($summary->monitoredCount);
});

it('sums up with the same number of queries whatever the number of tasks', function (): void {
    $queryCountFor = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        scheduledTaskMonitor()->summary();
        DB::disableQueryLog();

        return \count(DB::getQueryLog());
    };

    monitoredTask();
    $fewTasksQueryCount = $queryCountFor();

    foreach (range(1, 10) as $taskNumber) {
        $monitoredScheduledTask = monitoredTask(['name' => 'task:'.$taskNumber]);
        monitoredTaskLogItem($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-09 03:30:05');
    }

    expect($queryCountFor())->toBe($fewTasksQueryCount);
});

it('counts no tasks, runs or next task when nothing is monitored', function (): void {
    $summary = scheduledTaskMonitor()->summary();

    expect($summary->monitoredCount)->toBe(0)
        ->and($summary->statusCounts)->toBe(array_fill_keys(ScheduledTaskMonitor::STATUSES, 0))
        ->and($summary->runsTrend)->toBe(array_fill(0, 7, 0.0))
        ->and($summary->nextRun)->toBeNull()
        ->and($summary->lastFailure)->toBeNull()
        ->and($summary->longestProblems)
        ->toBeEmpty();
});

it('names the task that has been failing and the one that has been late the longest', function (): void {
    $monitoredScheduledTask = monitoredTask(['name' => 'backup:run', 'last_started_at' => now()->setTime(3, 30), 'last_failed_at' => now()->setTime(3, 30, 5)]);
    $failingForDays = monitoredTask(['name' => 'queue:prune', 'last_started_at' => now()->setTime(3, 30), 'last_failed_at' => now()->setTime(3, 30, 5)]);
    monitoredTaskLogItem($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, '2026-12-07 03:30:05');
    monitoredTaskLogItem($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-09 03:30:05');
    monitoredTaskLogItem($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, '2026-12-10 03:30:05');
    monitoredTaskLogItem($failingForDays, MonitoredScheduledTaskLogItem::TYPE_FAILED, '2026-12-08 03:30:05');
    monitoredTaskLogItem($failingForDays, MonitoredScheduledTaskLogItem::TYPE_FAILED, '2026-12-10 03:30:05');
    monitoredTask(['name' => 'model:prune', 'last_started_at' => now()->subDay()->setTime(3, 30), 'last_finished_at' => now()->subDay()->setTime(3, 30, 5)]);
    $lateForDays = monitoredTask(['name' => 'backup:clean', 'last_started_at' => now()->subDays(3)->setTime(3, 30, 2), 'last_finished_at' => now()->subDays(3)->setTime(3, 30, 5)]);

    expect(scheduledTaskMonitor()->summary()->longestProblems)->toBe([
        ScheduledTaskMonitor::STATUS_FAILED => ['taskId' => $failingForDays->id, 'taskName' => 'queue:prune', 'at' => '2026-12-08T03:30:05+00:00'],
        ScheduledTaskMonitor::STATUS_LATE => ['taskId' => $lateForDays->id, 'taskName' => 'backup:clean', 'at' => '2026-12-08T03:30:00+00:00'],
    ]);
});

it('says when a failed task started failing even when the history does not hold the failure', function (): void {
    $monitoredScheduledTask = monitoredTask(['last_started_at' => now()->setTime(3, 30), 'last_failed_at' => now()->setTime(3, 30, 5)]);

    expect(scheduledTaskMonitor()->failingSince([$monitoredScheduledTask])[$monitoredScheduledTask->id]->toDateTimeString())->toBe('2026-12-10 03:30:05');
});
