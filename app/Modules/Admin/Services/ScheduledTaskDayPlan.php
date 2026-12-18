<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\ScheduledTaskDayPlanData;
use App\Modules\Admin\Enums\ScheduledTaskRunSlotStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

/**
 * Builds today's plan of every scheduled task: what ran, what did not run and what comes next. A task due more than
 * `MAX_MARKS` times a day is grouped by hour, so one that runs every minute has 24 marks at most and its history is
 * counted in the database instead of being read run by run.
 *
 * @phpstan-import-type PlanMark from ScheduledTaskDayPlanData
 * @phpstan-import-type PlannedTask from ScheduledTaskDayPlanData
 */
final readonly class ScheduledTaskDayPlan
{
    /**
     * The most due times a day a task may have to be drawn run by run.
     */
    public const int MAX_MARKS = 12;

    private const string HOUR_FORMAT = 'Y-m-d H';

    public function __construct(
        private ScheduledTaskMonitor $scheduledTaskMonitor,
        private ScheduledTaskRunSlots $scheduledTaskRunSlots,
    ) {}

    /**
     * The plan of today, read with the same number of queries whatever the number of tasks.
     */
    public function today(): ScheduledTaskDayPlanData
    {
        $startsAt = CarbonImmutable::today();
        $endsAt = $startsAt->addDay();

        /** @var Collection<int, MonitoredScheduledTask> $monitoredScheduledTasks */
        $monitoredScheduledTasks = MonitoredScheduledTask::query()->orderBy('name')->get()->keyBy('id');

        $frequentTaskIds = [];
        $dueTimesByTask = [];

        foreach ($monitoredScheduledTasks as $monitoredScheduledTask) {
            $dueTimes = $this->dueTimes($monitoredScheduledTask, $startsAt, $endsAt, self::MAX_MARKS + 1);

            if (\count($dueTimes) > self::MAX_MARKS) {
                $frequentTaskIds[] = $monitoredScheduledTask->id;
            } elseif ($dueTimes !== []) {
                $dueTimesByTask[$monitoredScheduledTask->id] = $dueTimes;
            }
        }

        $hourlyCounts = $this->hourlyCounts($frequentTaskIds, $startsAt);

        $logItems = MonitoredScheduledTaskLogItem::query()
            ->select(['id', 'monitored_scheduled_task_id', 'type', 'created_at'])
            ->whereIn('monitored_scheduled_task_id', array_keys($dueTimesByTask))
            ->where('created_at', '>=', $startsAt)
            ->orderBy('id')
            ->get();

        $tasks = [];
        $frequentTasks = [];

        foreach ($monitoredScheduledTasks as $monitoredScheduledTask) {
            if (isset($dueTimesByTask[$monitoredScheduledTask->id])) {
                $tasks[] = $this->plannedTask($monitoredScheduledTask, $this->runMarks(
                    $monitoredScheduledTask,
                    $dueTimesByTask[$monitoredScheduledTask->id],
                    $logItems->where('monitored_scheduled_task_id', $monitoredScheduledTask->id)->values(),
                ));
            } elseif (\in_array($monitoredScheduledTask->id, $frequentTaskIds, true)) {
                $frequentTasks[] = $this->plannedTask($monitoredScheduledTask, $this->hourMarks(
                    $monitoredScheduledTask,
                    $startsAt,
                    $endsAt,
                    $hourlyCounts[$monitoredScheduledTask->id] ?? [],
                ));
            }
        }

        usort($tasks, static fn (array $first, array $second): int => $first['marks'][0]['at'] <=> $second['marks'][0]['at']);

        return new ScheduledTaskDayPlanData(
            startsAt: $startsAt->toIso8601String(),
            endsAt: $endsAt->toIso8601String(),
            now: CarbonImmutable::now()->toIso8601String(),
            tasks: $tasks,
            frequentTasks: $frequentTasks,
        );
    }

    /**
     * The first times the task is due in the given range, its end left out.
     *
     * @return list<CarbonImmutable>
     */
    private function dueTimes(MonitoredScheduledTask $monitoredScheduledTask, CarbonImmutable $startsAt, CarbonImmutable $endsAt, int $count): array
    {
        return array_values(array_filter(
            $this->scheduledTaskMonitor->dueTimesFrom($monitoredScheduledTask, $startsAt, $count),
            static fn (CarbonImmutable $dueAt): bool => $dueAt->lessThan($endsAt),
        ));
    }

    /**
     * One mark per due time. A due time still to come has no status.
     *
     * @param  list<CarbonImmutable>  $dueTimes
     * @param  Collection<int, MonitoredScheduledTaskLogItem>  $logItems
     * @return list<PlanMark>
     */
    private function runMarks(MonitoredScheduledTask $monitoredScheduledTask, array $dueTimes, Collection $logItems): array
    {
        $pastDueTimes = array_values(array_filter($dueTimes, static fn (CarbonImmutable $dueAt): bool => ! $dueAt->isFuture()));
        $slots = $this->scheduledTaskRunSlots->compare($monitoredScheduledTask, $pastDueTimes, $logItems);
        $marks = [];

        foreach ($dueTimes as $position => $dueAt) {
            $marks[] = [
                'at' => $dueAt->toIso8601String(),
                'status' => ($slots[$position] ?? null)?->status,
                'runs' => null,
            ];
        }

        return $marks;
    }

    /**
     * One mark per hour in which the task is due at least once.
     *
     * @param  array<string, array<string, int>>  $hourlyCounts
     * @return list<PlanMark>
     */
    private function hourMarks(MonitoredScheduledTask $monitoredScheduledTask, CarbonImmutable $startsAt, CarbonImmutable $endsAt, array $hourlyCounts): array
    {
        $marks = [];

        for ($hour = $startsAt; $hour->lessThan($endsAt); $hour = $hour->addHour()) {
            $firstDueAt = $this->dueTimes($monitoredScheduledTask, $hour, $hour->addHour(), 1)[0] ?? null;

            if (! $firstDueAt instanceof CarbonImmutable) {
                continue;
            }

            $counts = $hourlyCounts[$hour->format(self::HOUR_FORMAT)] ?? [];

            $marks[] = [
                'at' => $hour->toIso8601String(),
                'status' => $firstDueAt->isFuture() ? null : $this->hourStatus($monitoredScheduledTask, $firstDueAt, $counts),
                'runs' => ($counts[MonitoredScheduledTaskLogItem::TYPE_FINISHED] ?? 0) + ($counts[MonitoredScheduledTaskLogItem::TYPE_FAILED] ?? 0),
            ];
        }

        return $marks;
    }

    /**
     * The status of an hour of a frequent task: one failure marks the whole hour, and an hour in which nothing
     * started or was skipped follows the rule of a due time without a run.
     *
     * @param  array<string, int>  $counts  The log items of the hour, keyed by type.
     */
    private function hourStatus(MonitoredScheduledTask $monitoredScheduledTask, CarbonImmutable $firstDueAt, array $counts): ScheduledTaskRunSlotStatus
    {
        $hasStarts = isset($counts[MonitoredScheduledTaskLogItem::TYPE_STARTING]);

        return match (true) {
            isset($counts[MonitoredScheduledTaskLogItem::TYPE_FAILED]) => ScheduledTaskRunSlotStatus::Failed,
            $hasStarts && isset($counts[MonitoredScheduledTaskLogItem::TYPE_FINISHED]) => ScheduledTaskRunSlotStatus::Finished,
            $hasStarts => $firstDueAt->isCurrentHour() ? ScheduledTaskRunSlotStatus::Running : ScheduledTaskRunSlotStatus::NoData,
            isset($counts[MonitoredScheduledTaskLogItem::TYPE_SKIPPED]) => ScheduledTaskRunSlotStatus::Skipped,
            default => $this->scheduledTaskRunSlots->statusWithoutRun($monitoredScheduledTask, $firstDueAt),
        };
    }

    /**
     * The number of log items of each task since the given moment, keyed by task, hour and type.
     *
     * @param  list<int>  $taskIds
     * @return array<int, array<string, array<string, int>>>
     */
    private function hourlyCounts(array $taskIds, CarbonImmutable $startsAt): array
    {
        $hourlyCounts = [];

        $rows = MonitoredScheduledTaskLogItem::query()
            ->selectRaw("monitored_scheduled_task_id as task_id, DATE_FORMAT(created_at, '%Y-%m-%d %H') as run_hour, type, COUNT(*) as item_count")
            ->whereIn('monitored_scheduled_task_id', $taskIds)
            ->where('created_at', '>=', $startsAt)
            ->groupByRaw("monitored_scheduled_task_id, DATE_FORMAT(created_at, '%Y-%m-%d %H'), type")
            ->toBase()
            ->get();

        foreach ($rows as $row) {
            $taskId = $row->task_id ?? null;
            $runHour = $row->run_hour ?? null;
            $type = $row->type ?? null;
            $itemCount = $row->item_count ?? null;

            if (is_numeric($taskId) && \is_string($runHour) && \is_string($type) && is_numeric($itemCount)) {
                $hourlyCounts[(int) $taskId][$runHour][$type] = (int) $itemCount;
            }
        }

        return $hourlyCounts;
    }

    /**
     * @param  list<PlanMark>  $marks
     * @return PlannedTask
     */
    private function plannedTask(MonitoredScheduledTask $monitoredScheduledTask, array $marks): array
    {
        return ['id' => $monitoredScheduledTask->id, 'name' => $monitoredScheduledTask->name, 'marks' => $marks];
    }
}
