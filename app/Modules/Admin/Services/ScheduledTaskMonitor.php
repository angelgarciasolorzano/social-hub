<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\ScheduledTasksSummaryData;
use App\Modules\Admin\Enums\ScheduledTaskFrequency;
use Carbon\CarbonImmutable;
use Cron\CronExpression;
use DateTimeInterface;
use Generator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

/**
 * The single source of the state of the scheduled tasks that spatie/laravel-schedule-monitor records: the status of
 * each task (including late ones), its next and last due run, the duration of its last run, its recent runs and the
 * totals of the page's overview. The table, the overview, the run history, the health check and the dashboard read
 * it instead of working the state out on their own.
 *
 * @phpstan-import-type TaskMoment from ScheduledTasksSummaryData
 */
final class ScheduledTaskMonitor
{
    public const string STATUS_NEVER_RAN = 'never_ran';

    public const string STATUS_RUNNING = 'running';

    public const string STATUS_FAILED = 'failed';

    public const string STATUS_LATE = 'late';

    public const string STATUS_SKIPPED = 'skipped';

    public const string STATUS_FINISHED = 'finished';

    /**
     * The statuses in the order the page offers them in its filter.
     *
     * @var list<string>
     */
    public const array STATUSES = [
        self::STATUS_FAILED,
        self::STATUS_LATE,
        self::STATUS_RUNNING,
        self::STATUS_SKIPPED,
        self::STATUS_FINISHED,
        self::STATUS_NEVER_RAN,
    ];

    /**
     * The tasks the panel may run outside their schedule: they only read state and write metrics, so running them
     * again changes no data. Clean-ups and the backup are left out on purpose.
     *
     * @var list<string>
     */
    public const array SAFE_TO_RUN = ['horizon:snapshot', 'backup:monitor'];

    public const int RECENT_RUNS_LIMIT = 20;

    public const int NEXT_RUNS_COUNT = 5;

    private const int DUE_TIMES_CHUNK = 500;

    /**
     * The most characters of a run's output the history keeps in `meta.output`.
     */
    public const int OUTPUT_LIMIT = 10_000;

    /**
     * The `meta` key that marks a run whose output was cut to `OUTPUT_LIMIT` characters.
     */
    public const string OUTPUT_TRUNCATED_META_KEY = 'output_truncated';

    private const int TREND_DAYS = 7;

    /**
     * The log item types that close a run.
     *
     * @var list<string>
     */
    private const array RUN_RESULT_TYPES = [
        MonitoredScheduledTaskLogItem::TYPE_FINISHED,
        MonitoredScheduledTaskLogItem::TYPE_FAILED,
    ];

    /**
     * The status of the task: running while its last start has no end, late when it missed its last due run, and
     * otherwise the result of its last run (failed, skipped or finished), or never ran.
     *
     * @return value-of<self::STATUSES>
     */
    public function status(MonitoredScheduledTask $monitoredScheduledTask): string
    {
        $lastStartedAt = $monitoredScheduledTask->last_started_at;
        $lastEndedAt = $this->latestOf($monitoredScheduledTask->last_finished_at, $monitoredScheduledTask->last_failed_at);

        if ($lastStartedAt !== null && (! $lastEndedAt instanceof CarbonImmutable || $lastStartedAt->greaterThan($lastEndedAt))) {
            return self::STATUS_RUNNING;
        }

        if ($this->isLate($monitoredScheduledTask)) {
            return self::STATUS_LATE;
        }

        $lastSkippedAt = $monitoredScheduledTask->last_skipped_at;

        if ($lastSkippedAt !== null && (! $lastEndedAt instanceof CarbonImmutable || $lastSkippedAt->greaterThan($lastEndedAt))) {
            return self::STATUS_SKIPPED;
        }

        if (! $lastEndedAt instanceof CarbonImmutable) {
            return self::STATUS_NEVER_RAN;
        }

        $lastFailedAt = $monitoredScheduledTask->last_failed_at;

        return $lastFailedAt !== null && $lastFailedAt->greaterThanOrEqualTo($lastEndedAt)
            ? self::STATUS_FAILED
            : self::STATUS_FINISHED;
    }

    /**
     * Whether the task missed its last due run: the run and its grace time are over, the scheduler neither started
     * nor skipped it since, and the task was already registered when the run was due, so a recent
     * `schedule-monitor:sync` does not count as a missed run.
     */
    public function isLate(MonitoredScheduledTask $monitoredScheduledTask): bool
    {
        $previousDueAt = $this->previousDueAt($monitoredScheduledTask);

        if (! $previousDueAt instanceof CarbonImmutable) {
            return false;
        }

        if ($previousDueAt->addMinutes($monitoredScheduledTask->grace_time_in_minutes)->isFuture()) {
            return false;
        }

        $registeredAt = $monitoredScheduledTask->created_at;

        if ($registeredAt !== null && $registeredAt->greaterThan($previousDueAt)) {
            return false;
        }

        $lastActivityAt = $this->latestOf($monitoredScheduledTask->last_started_at, $monitoredScheduledTask->last_skipped_at);

        return ! $lastActivityAt instanceof CarbonImmutable || $lastActivityAt->lessThan($previousDueAt);
    }

    /**
     * The first run the late task missed: its first due time after it last started or was skipped, or since it was
     * registered when it never did.
     */
    public function lateSince(MonitoredScheduledTask $monitoredScheduledTask): ?CarbonImmutable
    {
        $lastActivityAt = $this->latestOf($monitoredScheduledTask->last_started_at, $monitoredScheduledTask->last_skipped_at)
            ?? $monitoredScheduledTask->created_at?->toImmutable();

        return $lastActivityAt instanceof CarbonImmutable
            ? $this->dueTimesFrom($monitoredScheduledTask, $lastActivityAt->addMinute(), 1)[0] ?? null
            : $this->previousDueAt($monitoredScheduledTask);
    }

    /**
     * When each of the given failed tasks started failing, keyed by task id and read in one query: its first failed run
     * after the last one that finished, or its last failure when the history does not hold it.
     *
     * @param  list<MonitoredScheduledTask>  $monitoredScheduledTasks
     * @return array<int, CarbonImmutable>
     */
    public function failingSince(array $monitoredScheduledTasks): array
    {
        if ($monitoredScheduledTasks === []) {
            return [];
        }

        $logTable = (new MonitoredScheduledTaskLogItem)->getTable();

        $firstFailures = MonitoredScheduledTaskLogItem::query()
            ->whereIn('monitored_scheduled_task_id', array_column($monitoredScheduledTasks, 'id'))
            ->where('type', MonitoredScheduledTaskLogItem::TYPE_FAILED)
            ->whereNotExists(static fn (QueryBuilder $queryBuilder): QueryBuilder => $queryBuilder
                ->from($logTable, 'later_runs')
                ->whereColumn('later_runs.monitored_scheduled_task_id', $logTable.'.monitored_scheduled_task_id')
                ->whereColumn('later_runs.id', '>', $logTable.'.id')
                ->where('later_runs.type', MonitoredScheduledTaskLogItem::TYPE_FINISHED))
            ->groupBy('monitored_scheduled_task_id')
            ->toBase()
            ->selectRaw('monitored_scheduled_task_id, MIN(created_at) as first_failed_at')
            ->pluck('first_failed_at', 'monitored_scheduled_task_id');

        $failingSince = [];

        foreach ($monitoredScheduledTasks as $monitoredScheduledTask) {
            $firstFailedAt = $firstFailures->get($monitoredScheduledTask->id);
            $since = \is_string($firstFailedAt)
                ? CarbonImmutable::parse($firstFailedAt)
                : $monitoredScheduledTask->last_failed_at?->toImmutable();

            if ($since instanceof CarbonImmutable) {
                $failingSince[$monitoredScheduledTask->id] = $since;
            }
        }

        return $failingSince;
    }

    /**
     * The next time the task is due, or null when its cron expression is not valid.
     */
    public function nextRunAt(MonitoredScheduledTask $monitoredScheduledTask): ?CarbonImmutable
    {
        $cronExpression = $this->cronExpression($monitoredScheduledTask);

        return $cronExpression instanceof CronExpression
            ? $this->toApplicationTime($cronExpression->getNextRunDate(CarbonImmutable::now(), 0, false, $this->timezone($monitoredScheduledTask)))
            : null;
    }

    /**
     * The next times the task is due, soonest first and in the application time, read like `nextRunAt()`; an
     * empty list when its cron expression is not valid.
     *
     * @return list<CarbonImmutable>
     */
    public function nextRunsAt(MonitoredScheduledTask $monitoredScheduledTask, int $count = self::NEXT_RUNS_COUNT): array
    {
        $cronExpression = $this->cronExpression($monitoredScheduledTask);

        if (! $cronExpression instanceof CronExpression) {
            return [];
        }

        return array_values(array_map(
            $this->toApplicationTime(...),
            $cronExpression->getMultipleRunDates($count, CarbonImmutable::now(), false, false, $this->timezone($monitoredScheduledTask)),
        ));
    }

    /**
     * The last time the task was due, now included, or null when its cron expression is not valid.
     */
    public function previousDueAt(MonitoredScheduledTask $monitoredScheduledTask): ?CarbonImmutable
    {
        $cronExpression = $this->cronExpression($monitoredScheduledTask);

        return $cronExpression instanceof CronExpression
            ? $this->toApplicationTime($cronExpression->getPreviousRunDate(CarbonImmutable::now(), 0, true, $this->timezone($monitoredScheduledTask)))
            : null;
    }

    /**
     * The last times the task was due, now included, oldest first and in the application time, read like
     * `previousDueAt()`; an empty list when its cron expression is not valid.
     *
     * @return list<CarbonImmutable>
     */
    public function previousDueTimes(MonitoredScheduledTask $monitoredScheduledTask, int $count): array
    {
        $cronExpression = $this->cronExpression($monitoredScheduledTask);

        if (! $cronExpression instanceof CronExpression) {
            return [];
        }

        return array_reverse(array_values(array_map(
            $this->toApplicationTime(...),
            $cronExpression->getMultipleRunDates($count, CarbonImmutable::now(), true, true, $this->timezone($monitoredScheduledTask)),
        )));
    }

    /**
     * How often the task is due, counted over the seven days from today, or null when its cron expression is not
     * valid.
     */
    public function frequency(MonitoredScheduledTask $monitoredScheduledTask): ?ScheduledTaskFrequency
    {
        if (! $this->cronExpression($monitoredScheduledTask) instanceof CronExpression) {
            return null;
        }

        $startsAt = CarbonImmutable::today();
        $endsAt = $startsAt->addWeek();
        $dueTimesInAWeek = \count(array_filter(
            $this->dueTimesFrom($monitoredScheduledTask, $startsAt, CarbonImmutable::DAYS_PER_WEEK + 1),
            static fn (CarbonImmutable $dueAt): bool => $dueAt->lessThan($endsAt),
        ));

        return match (true) {
            $dueTimesInAWeek > CarbonImmutable::DAYS_PER_WEEK => ScheduledTaskFrequency::SeveralTimesADay,
            $dueTimesInAWeek === CarbonImmutable::DAYS_PER_WEEK => ScheduledTaskFrequency::Daily,
            default => ScheduledTaskFrequency::LessThanDaily,
        };
    }

    /**
     * The first times the task is due from the given moment, that moment included, soonest first and in the
     * application time; an empty list when its cron expression is not valid.
     *
     * @return list<CarbonImmutable>
     */
    public function dueTimesFrom(MonitoredScheduledTask $monitoredScheduledTask, CarbonImmutable $from, int $count): array
    {
        $cronExpression = $this->cronExpression($monitoredScheduledTask);

        if (! $cronExpression instanceof CronExpression) {
            return [];
        }

        return array_values(array_map(
            $this->toApplicationTime(...),
            $cronExpression->getMultipleRunDates($count, $from, false, true, $this->timezone($monitoredScheduledTask)),
        ));
    }

    /**
     * Every time the task was due from the given moment until now, both included, soonest first and in the
     * application time; none when its cron expression is not valid. They are read in chunks, so a task that runs every
     * few minutes does not hold a month of them in memory.
     *
     * @return Generator<int, CarbonImmutable>
     */
    public function dueTimesSince(MonitoredScheduledTask $monitoredScheduledTask, CarbonImmutable $from): Generator
    {
        $now = CarbonImmutable::now();
        $chunkStartsAt = $from;

        while (($dueTimes = $this->dueTimesFrom($monitoredScheduledTask, $chunkStartsAt, self::DUE_TIMES_CHUNK)) !== []) {
            foreach ($dueTimes as $dueTime) {
                if ($dueTime->greaterThan($now)) {
                    return;
                }

                if ($dueTime->greaterThanOrEqualTo($from)) {
                    yield $dueTime;
                }

                $chunkStartsAt = $dueTime->addMinute();
            }
        }
    }

    /**
     * The duration of the last finished run of the task, in seconds, or null when it never finished a run.
     */
    public function lastRuntimeInSeconds(MonitoredScheduledTask $monitoredScheduledTask): ?float
    {
        return $this->lastRuntimesInSeconds([$monitoredScheduledTask])[$monitoredScheduledTask->id] ?? null;
    }

    /**
     * The duration of the last finished run of each task, in seconds and keyed by the task's id, read with one query
     * whatever the number of tasks. A task that never finished a run is left out.
     *
     * @param  list<MonitoredScheduledTask>  $monitoredScheduledTasks
     * @return array<int, float>
     */
    public function lastRuntimesInSeconds(array $monitoredScheduledTasks): array
    {
        $taskIds = array_map(
            static fn (MonitoredScheduledTask $monitoredScheduledTask): int => $monitoredScheduledTask->id,
            $monitoredScheduledTasks,
        );

        if ($taskIds === []) {
            return [];
        }

        $builder = MonitoredScheduledTaskLogItem::query()
            ->selectRaw('MAX(id)')
            ->whereIn('monitored_scheduled_task_id', $taskIds)
            ->where('type', MonitoredScheduledTaskLogItem::TYPE_FINISHED)
            ->groupBy('monitored_scheduled_task_id');

        $runtimes = [];

        foreach (MonitoredScheduledTaskLogItem::query()->whereIn('id', $builder)->get() as $logItem) {
            $runtime = $logItem->meta['runtime'] ?? null;

            if (is_numeric($runtime)) {
                $runtimes[$logItem->monitored_scheduled_task_id] = (float) $runtime;
            }
        }

        return $runtimes;
    }

    /**
     * The latest runs of the task, newest first: one log item per run that ended (finished, failed or skipped), and
     * the start of the run in progress, if any, at the top. The start of a run that already ended is left out.
     *
     * @return Collection<int, MonitoredScheduledTaskLogItem>
     */
    public function recentRuns(MonitoredScheduledTask $monitoredScheduledTask, int $limit = self::RECENT_RUNS_LIMIT): Collection
    {
        $logItems = MonitoredScheduledTaskLogItem::query()
            ->where('monitored_scheduled_task_id', $monitoredScheduledTask->id)
            ->latest('id')
            ->limit($limit * 2 + 1)
            ->get();

        return $logItems
            ->reject(static fn (MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem, int $position): bool => $monitoredScheduledTaskLogItem->type === MonitoredScheduledTaskLogItem::TYPE_STARTING && $position > 0)
            ->take($limit)
            ->values();
    }

    /**
     * Whether the panel may run the task outside its schedule.
     */
    public function isSafeToRun(MonitoredScheduledTask $monitoredScheduledTask): bool
    {
        return \in_array($monitoredScheduledTask->name, self::SAFE_TO_RUN, true);
    }

    /**
     * How many monitored tasks are late and how many failed on their last run, in one query.
     *
     * @return array{late: int, failed: int}
     */
    public function problemTaskCounts(): array
    {
        $statusCounts = $this->statusCounts(MonitoredScheduledTask::query()->get());

        return [
            'late' => $statusCounts[self::STATUS_LATE],
            'failed' => $statusCounts[self::STATUS_FAILED],
        ];
    }

    /**
     * The totals of the page's overview, read with the same number of queries whatever the number of tasks or runs.
     */
    public function summary(): ScheduledTasksSummaryData
    {
        /** @var Collection<int, MonitoredScheduledTask> $monitoredScheduledTasks */
        $monitoredScheduledTasks = MonitoredScheduledTask::query()->get();

        $now = CarbonImmutable::now();
        $trendStartsAt = $now->startOfDay()->subDays(self::TREND_DAYS - 1);
        $dailyCounts = $this->dailyRunCounts($trendStartsAt);

        $builder = MonitoredScheduledTaskLogItem::query()
            ->whereIn('type', self::RUN_RESULT_TYPES)
            ->where('created_at', '>=', $now->subDays(self::TREND_DAYS));
        $failuresOfLastWeek = (clone $builder)->where('type', MonitoredScheduledTaskLogItem::TYPE_FAILED);
        $lastFailure = (clone $failuresOfLastWeek)->latest('id')->first();
        $lastFailedTask = $monitoredScheduledTasks->find($lastFailure?->monitored_scheduled_task_id);

        $nextTask = null;
        $nextRunAt = null;

        foreach ($monitoredScheduledTasks as $monitoredScheduledTask) {
            $taskNextRunAt = $this->nextRunAt($monitoredScheduledTask);

            if ($taskNextRunAt instanceof CarbonImmutable && (! $nextRunAt instanceof CarbonImmutable || $taskNextRunAt->lessThan($nextRunAt))) {
                $nextTask = $monitoredScheduledTask;
                $nextRunAt = $taskNextRunAt;
            }
        }

        return new ScheduledTasksSummaryData(
            monitoredCount: $monitoredScheduledTasks->count(),
            statusCounts: $this->statusCounts($monitoredScheduledTasks),
            runsInLastDay: MonitoredScheduledTaskLogItem::query()
                ->whereIn('type', self::RUN_RESULT_TYPES)
                ->where('created_at', '>=', $now->subDay())
                ->count(),
            runsTrend: $this->trend($dailyCounts, $trendStartsAt, self::RUN_RESULT_TYPES),
            runsInLastWeek: $builder->count(),
            failuresInLastWeek: $failuresOfLastWeek->count(),
            failuresTrend: $this->trend($dailyCounts, $trendStartsAt, [MonitoredScheduledTaskLogItem::TYPE_FAILED]),
            longestProblems: $this->longestProblems($monitoredScheduledTasks),
            nextRun: $this->taskMoment($nextTask, $nextRunAt),
            lastFailure: $this->taskMoment($lastFailedTask, $lastFailure?->created_at?->toImmutable()),
        );
    }

    /**
     * The task that has been failing the longest and the one that has been late the longest, when there is one.
     *
     * @param  Collection<int, MonitoredScheduledTask>  $monitoredScheduledTasks
     * @return array<string, TaskMoment>
     */
    private function longestProblems(Collection $monitoredScheduledTasks): array
    {
        $failedTasks = array_values($monitoredScheduledTasks->filter(fn (MonitoredScheduledTask $monitoredScheduledTask): bool => $this->status($monitoredScheduledTask) === self::STATUS_FAILED)->all());
        $problemsSince = [self::STATUS_FAILED => $this->failingSince($failedTasks), self::STATUS_LATE => []];

        foreach ($monitoredScheduledTasks as $monitoredScheduledTask) {
            $lateSince = $this->status($monitoredScheduledTask) === self::STATUS_LATE ? $this->lateSince($monitoredScheduledTask) : null;

            if ($lateSince instanceof CarbonImmutable) {
                $problemsSince[self::STATUS_LATE][$monitoredScheduledTask->id] = $lateSince;
            }
        }

        $longestProblems = [];

        foreach ($problemsSince as $status => $sinceByTask) {
            asort($sinceByTask);
            $taskId = array_key_first($sinceByTask);
            $taskMoment = $taskId === null ? null : $this->taskMoment($monitoredScheduledTasks->find($taskId), $sinceByTask[$taskId]);

            if ($taskMoment !== null) {
                $longestProblems[$status] = $taskMoment;
            }
        }

        return $longestProblems;
    }

    /**
     * @return TaskMoment|null
     */
    private function taskMoment(?MonitoredScheduledTask $monitoredScheduledTask, ?CarbonImmutable $at): ?array
    {
        return $monitoredScheduledTask instanceof MonitoredScheduledTask && $at instanceof CarbonImmutable
            ? ['taskId' => $monitoredScheduledTask->id, 'taskName' => $monitoredScheduledTask->name, 'at' => $at->toIso8601String()]
            : null;
    }

    /**
     * How many of the given tasks are in each status, in the order of `STATUSES` and with zero for a status without
     * tasks.
     *
     * @param  Collection<int, MonitoredScheduledTask>  $monitoredScheduledTasks
     * @return array<value-of<self::STATUSES>, int>
     */
    private function statusCounts(Collection $monitoredScheduledTasks): array
    {
        $statusCounts = array_fill_keys(self::STATUSES, 0);

        foreach ($monitoredScheduledTasks as $monitoredScheduledTask) {
            $statusCounts[$this->status($monitoredScheduledTask)]++;
        }

        return $statusCounts;
    }

    /**
     * The number of finished and failed runs of each day since the given start, keyed by day and then by type.
     *
     * @return array<string, array<string, int>>
     */
    private function dailyRunCounts(CarbonImmutable $startsAt): array
    {
        $dailyCounts = [];

        $rows = MonitoredScheduledTaskLogItem::query()
            ->selectRaw('DATE(created_at) as run_day, type, COUNT(*) as run_count')
            ->whereIn('type', self::RUN_RESULT_TYPES)
            ->where('created_at', '>=', $startsAt)
            ->groupByRaw('DATE(created_at), type')
            ->toBase()
            ->get();

        foreach ($rows as $row) {
            $runDay = $row->run_day ?? null;
            $type = $row->type ?? null;
            $runCount = $row->run_count ?? null;

            if (\is_string($runDay) && \is_string($type) && is_numeric($runCount)) {
                $dailyCounts[$runDay][$type] = (int) $runCount;
            }
        }

        return $dailyCounts;
    }

    /**
     * One count per day since the start, oldest first, adding up the given types.
     *
     * @param  array<string, array<string, int>>  $dailyCounts
     * @param  list<string>  $types
     * @return list<float>
     */
    private function trend(array $dailyCounts, CarbonImmutable $startsAt, array $types): array
    {
        $trend = [];

        for ($dayOffset = 0; $dayOffset < self::TREND_DAYS; $dayOffset++) {
            $countsOfDay = $dailyCounts[$startsAt->addDays($dayOffset)->toDateString()] ?? [];
            $trend[] = (float) array_sum(array_intersect_key($countsOfDay, array_flip($types)));
        }

        return $trend;
    }

    private function cronExpression(MonitoredScheduledTask $monitoredScheduledTask): ?CronExpression
    {
        $expression = $monitoredScheduledTask->cron_expression;

        return CronExpression::isValidExpression($expression)
            ? new CronExpression($expression)
            : null;
    }

    /**
     * The timezone the task is scheduled in: its own when `schedule-monitor:sync` stored one, the application's
     * otherwise.
     */
    private function timezone(MonitoredScheduledTask $monitoredScheduledTask): string
    {
        $timezone = $monitoredScheduledTask->timezone;

        return \is_string($timezone) && $timezone !== '' ? $timezone : config('app.timezone');
    }

    private function toApplicationTime(DateTimeInterface $dateTime): CarbonImmutable
    {
        return CarbonImmutable::instance($dateTime)->setTimezone(config('app.timezone'));
    }

    private function latestOf(?CarbonImmutable $first, ?CarbonImmutable $second): ?CarbonImmutable
    {
        if (! $first instanceof CarbonImmutable) {
            return $second;
        }

        if (! $second instanceof CarbonImmutable) {
            return $first;
        }

        return $first->greaterThan($second) ? $first : $second;
    }
}
