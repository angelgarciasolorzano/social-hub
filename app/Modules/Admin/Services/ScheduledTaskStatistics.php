<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\ScheduledTaskPeriodStatisticsData;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

/**
 * The single source of the figures of one scheduled task's detail page, read from its schedule-monitor history.
 * A run is a finished or failed log item, the manual runs from the panel included, as on the overview cards; starts
 * and skips are not runs. Durations and memory come from the finished runs only, because a failed run may stop at
 * any point.
 */
final class ScheduledTaskStatistics
{
    /**
     * The percentile of the slow-run duration.
     */
    private const int SLOW_RUN_PERCENTILE = 95;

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
