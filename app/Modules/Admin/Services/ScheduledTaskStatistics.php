<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\ScheduledTaskPeriodStatisticsData;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

/**
 * @phpstan-type DailyRunCount array{date: string, finished: int, failed: int, missed: int}
 * @phpstan-type RuntimePoint array{at: string, seconds: float}
 *
 * The single source of the figures of one scheduled task's detail page, read from its schedule-monitor history.
 * A run is a finished or failed log item, the manual runs from the panel included, as on the overview cards; starts
 * and skips are not runs. Durations and memory come from the finished runs only, because a failed run may stop at
 * any point. A time the task was due and never ran is counted apart, as missed: the history has no log item for it, so
 * it comes from `ScheduledTaskRunSlots` and does not change the success rate.
 */
final readonly class ScheduledTaskStatistics
{
    /**
     * The percentile of the slow-run duration.
     */
    private const int SLOW_RUN_PERCENTILE = 95;

    /**
     * The most points the duration chart draws, so a task that runs every few minutes is not drawn run by run.
     */
    public const int MAX_RUNTIME_POINTS = 200;

    /**
     * The log item types that close a run.
     *
     * @var list<string>
     */
    private const array RUN_RESULT_TYPES = [
        MonitoredScheduledTaskLogItem::TYPE_FINISHED,
        MonitoredScheduledTaskLogItem::TYPE_FAILED,
    ];

    public function __construct(private ScheduledTaskRunSlots $scheduledTaskRunSlots) {}

    /**
     * The task's figures over the last given days, now included.
     */
    public function forPeriod(MonitoredScheduledTask $monitoredScheduledTask, int $days): ScheduledTaskPeriodStatisticsData
    {
        $runs = $this->runsOfPeriod($monitoredScheduledTask, $days);
        $finishedRuns = $runs->where('type', MonitoredScheduledTaskLogItem::TYPE_FINISHED);
        $failedRuns = $runs->where('type', MonitoredScheduledTaskLogItem::TYPE_FAILED);

        $runtimes = $this->numericMeta($finishedRuns, 'runtime');
        $memoryUsages = $this->numericMeta($finishedRuns, 'memory');

        /** @var MonitoredScheduledTaskLogItem|null $lastFailedRun */
        $lastFailedRun = $failedRuns->sortByDesc('id')->first();
        $lastFailureMessage = $lastFailedRun?->meta['failure_message'] ?? null;

        return new ScheduledTaskPeriodStatisticsData(
            days: $days,
            runs: $runs->count(),
            failures: $failedRuns->count(),
            missed: array_sum($this->scheduledTaskRunSlots->missedCountsByDay($monitoredScheduledTask, CarbonImmutable::now()->subDays($days))),
            successRate: $runs->isEmpty() ? null : round($finishedRuns->count() / $runs->count() * 100, 1),
            averageRuntimeInSeconds: $runtimes === [] ? null : round(array_sum($runtimes) / \count($runtimes), 2),
            p95RuntimeInSeconds: $runtimes === [] ? null : round($this->percentile($runtimes, self::SLOW_RUN_PERCENTILE), 2),
            averageMemoryInBytes: $memoryUsages === [] ? null : (int) round(array_sum($memoryUsages) / \count($memoryUsages)),
            maxMemoryInBytes: $memoryUsages === [] ? null : (int) max($memoryUsages),
            lastFailedAt: $lastFailedRun?->created_at?->toIso8601String(),
            lastFailureMessage: \is_string($lastFailureMessage) && $lastFailureMessage !== '' ? $lastFailureMessage : null,
        );
    }

    /**
     * The task's finished, failed and missed runs per day over the last given days, oldest first and today last, a day
     * without runs included with zeros. Days are counted in the application's timezone.
     *
     * @return list<DailyRunCount>
     */
    public function dailyRunCounts(MonitoredScheduledTask $monitoredScheduledTask, int $days): array
    {
        $firstDay = CarbonImmutable::today()->subDays($days - 1);
        $countsByDay = [];

        $rows = MonitoredScheduledTaskLogItem::query()
            ->selectRaw('DATE(created_at) as run_day, type, COUNT(*) as run_count')
            ->where('monitored_scheduled_task_id', $monitoredScheduledTask->id)
            ->whereIn('type', self::RUN_RESULT_TYPES)
            ->where('created_at', '>=', $firstDay)
            ->groupByRaw('DATE(created_at), type')
            ->toBase()
            ->get();

        foreach ($rows as $row) {
            $runDay = $row->run_day ?? null;
            $type = $row->type ?? null;
            $runCount = $row->run_count ?? null;

            if (\is_string($runDay) && \is_string($type) && is_numeric($runCount)) {
                $countsByDay[$runDay][$type] = (int) $runCount;
            }
        }

        $missedCountsByDay = $this->scheduledTaskRunSlots->missedCountsByDay($monitoredScheduledTask, $firstDay);
        $dailyRunCounts = [];

        for ($dayOffset = 0; $dayOffset < $days; $dayOffset++) {
            $date = $firstDay->addDays($dayOffset)->toDateString();
            $dailyRunCounts[] = [
                'date' => $date,
                'finished' => $countsByDay[$date][MonitoredScheduledTaskLogItem::TYPE_FINISHED] ?? 0,
                'failed' => $countsByDay[$date][MonitoredScheduledTaskLogItem::TYPE_FAILED] ?? 0,
                'missed' => $missedCountsByDay[$date] ?? 0,
            ];
        }

        return $dailyRunCounts;
    }

    /**
     * When each finished run of the last given days ended and how long it took, oldest first. Past
     * `MAX_RUNTIME_POINTS` runs, evenly spread runs are kept, the first and the latest always among them.
     *
     * @return list<RuntimePoint>
     */
    public function runtimeSeries(MonitoredScheduledTask $monitoredScheduledTask, int $days): array
    {
        $points = [];

        $finishedRuns = MonitoredScheduledTaskLogItem::query()
            ->where('monitored_scheduled_task_id', $monitoredScheduledTask->id)
            ->where('type', MonitoredScheduledTaskLogItem::TYPE_FINISHED)
            ->where('created_at', '>=', CarbonImmutable::now()->subDays($days))
            ->orderBy('id')
            ->get();

        foreach ($finishedRuns as $finishedRun) {
            $runtime = $finishedRun->meta['runtime'] ?? null;

            if (is_numeric($runtime) && $finishedRun->created_at !== null) {
                $points[] = ['at' => $finishedRun->created_at->toIso8601String(), 'seconds' => (float) $runtime];
            }
        }

        return $this->spreadOut($points, self::MAX_RUNTIME_POINTS);
    }

    /**
     * At most the given number of the points, evenly spread, keeping the first and the last.
     *
     * @param  list<RuntimePoint>  $points
     * @return list<RuntimePoint>
     */
    private function spreadOut(array $points, int $maximum): array
    {
        $count = \count($points);

        if ($count <= $maximum) {
            return $points;
        }

        $spreadPoints = [];

        for ($position = 0; $position < $maximum; $position++) {
            $spreadPoints[] = $points[(int) round($position * ($count - 1) / ($maximum - 1))];
        }

        return $spreadPoints;
    }

    /**
     * The task's finished and failed log items of the last given days.
     *
     * @return Collection<int, MonitoredScheduledTaskLogItem>
     */
    private function runsOfPeriod(MonitoredScheduledTask $monitoredScheduledTask, int $days): Collection
    {
        return MonitoredScheduledTaskLogItem::query()
            ->where('monitored_scheduled_task_id', $monitoredScheduledTask->id)
            ->whereIn('type', self::RUN_RESULT_TYPES)
            ->where('created_at', '>=', CarbonImmutable::now()->subDays($days))
            ->get();
    }

    /**
     * The numeric values of a `meta` key across the log items, the ones without it left out.
     *
     * @param  Collection<int, MonitoredScheduledTaskLogItem>  $logItems
     * @return list<float>
     */
    private function numericMeta(Collection $logItems, string $key): array
    {
        $values = [];

        foreach ($logItems as $logItem) {
            $value = $logItem->meta[$key] ?? null;

            if (is_numeric($value)) {
                $values[] = (float) $value;
            }
        }

        return $values;
    }

    /**
     * The nearest-rank percentile of the values: the smallest value that at least the given percent of them do not
     * exceed.
     *
     * @param  non-empty-list<float>  $values
     */
    private function percentile(array $values, int $percent): float
    {
        sort($values);

        return $values[max(0, (int) ceil($percent / 100 * \count($values)) - 1)];
    }
}
