<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\ScheduledTaskRunSlotData;
use App\Modules\Admin\Enums\ScheduledTaskRunSlotStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Config;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

/**
 * Compares the times a scheduled task was due with its schedule-monitor history, so a run that never happened shows
 * up too: the history alone only holds the runs that did. A due time owns the starts and skips until the next one,
 * and the first of them decides its status, so running the task by hand later does not hide a failure.
 *
 * @phpstan-type Run array{at: CarbonImmutable, status: ScheduledTaskRunSlotStatus}
 */
final readonly class ScheduledTaskRunSlots
{
    public const int LAST_SLOTS_COUNT = 30;

    public function __construct(private ScheduledTaskMonitor $scheduledTaskMonitor) {}

    /**
     * The last times the task was due with their status, oldest first, read with one query. An empty list when its
     * cron expression is not valid.
     *
     * @return list<ScheduledTaskRunSlotData>
     */
    public function lastSlots(MonitoredScheduledTask $monitoredScheduledTask, int $count = self::LAST_SLOTS_COUNT): array
    {
        $dueTimes = $this->scheduledTaskMonitor->previousDueTimes($monitoredScheduledTask, $count);

        if ($dueTimes === []) {
            return [];
        }

        $logItems = MonitoredScheduledTaskLogItem::query()
            ->select(['id', 'type', 'created_at'])
            ->where('monitored_scheduled_task_id', $monitoredScheduledTask->id)
            ->where('created_at', '>=', $dueTimes[0])
            ->orderBy('id')
            ->get();

        return $this->compare($monitoredScheduledTask, $dueTimes, $logItems);
    }

    /**
     * The given due times of the task, oldest first and none of them in the future, with their status in its
     * history since the first one.
     *
     * @param  list<CarbonImmutable>  $dueTimes
     * @param  Collection<int, MonitoredScheduledTaskLogItem>  $logItems  Ordered by id.
     * @return list<ScheduledTaskRunSlotData>
     */
    public function compare(MonitoredScheduledTask $monitoredScheduledTask, array $dueTimes, Collection $logItems): array
    {
        $runs = $this->runs($logItems);
        $slots = [];

        foreach ($dueTimes as $position => $dueAt) {
            $slots[] = new ScheduledTaskRunSlotData(
                dueAt: $dueAt->toIso8601String(),
                status: $this->firstRunStatus($runs, $dueAt, $dueTimes[$position + 1] ?? null)
                    ?? $this->statusWithoutRun($monitoredScheduledTask, $dueAt),
            );
        }

        return $slots;
    }

    /**
     * The runs and the skips of the history, oldest first: each start with the result recorded before the next
     * start. The history is read backwards, so the result of a start is already known when the start is reached; only
     * the latest start may still be running.
     *
     * @param  Collection<int, MonitoredScheduledTaskLogItem>  $logItems
     * @return list<Run>
     */
    private function runs(Collection $logItems): array
    {
        $runs = [];
        $result = ScheduledTaskRunSlotStatus::Running;

        foreach ($logItems->reverse() as $logItem) {
            if ($logItem->created_at === null) {
                continue;
            }

            if ($logItem->type === MonitoredScheduledTaskLogItem::TYPE_SKIPPED) {
                $runs[] = ['at' => $logItem->created_at, 'status' => ScheduledTaskRunSlotStatus::Skipped];
            } elseif ($logItem->type === MonitoredScheduledTaskLogItem::TYPE_STARTING) {
                $runs[] = ['at' => $logItem->created_at, 'status' => $result];
                $result = ScheduledTaskRunSlotStatus::NoData;
            } else {
                $result = $this->endStatus($logItem);
            }
        }

        return array_reverse($runs);
    }

    /**
     * The status of a run from the log item that closed it.
     */
    private function endStatus(MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): ScheduledTaskRunSlotStatus
    {
        return $monitoredScheduledTaskLogItem->type === MonitoredScheduledTaskLogItem::TYPE_FAILED
            ? ScheduledTaskRunSlotStatus::Failed
            : ScheduledTaskRunSlotStatus::Finished;
    }

    /**
     * The status of the first run from the due time until the next one, or null without one.
     *
     * @param  list<Run>  $runs
     */
    private function firstRunStatus(array $runs, CarbonImmutable $dueAt, ?CarbonImmutable $nextDueAt): ?ScheduledTaskRunSlotStatus
    {
        $run = array_find(
            $runs,
            static fn (array $run): bool => $run['at']->greaterThanOrEqualTo($dueAt)
                && (! $nextDueAt instanceof CarbonImmutable || $run['at']->lessThan($nextDueAt)),
        );

        return $run['status'] ?? null;
    }

    /**
     * The status of a due time that is not in the future and has no run, with the rule of `ScheduledTaskMonitor::isLate()`.
     */
    public function statusWithoutRun(MonitoredScheduledTask $monitoredScheduledTask, CarbonImmutable $dueAt): ScheduledTaskRunSlotStatus
    {
        $registeredAt = $monitoredScheduledTask->created_at;
        $historyStartsAt = CarbonImmutable::now()->subDays(Config::integer('schedule-monitor.delete_log_items_older_than_days'));

        if ($dueAt->lessThan($historyStartsAt) || ($registeredAt !== null && $registeredAt->greaterThan($dueAt))) {
            return ScheduledTaskRunSlotStatus::NoData;
        }

        return $dueAt->addMinutes($monitoredScheduledTask->grace_time_in_minutes)->isFuture()
            ? ScheduledTaskRunSlotStatus::Pending
            : ScheduledTaskRunSlotStatus::Missed;
    }
}
