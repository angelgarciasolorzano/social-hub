<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use Spatie\LaravelData\Data;

/**
 * The totals of the scheduled tasks page's overview: how many tasks are monitored and how they ran.
 * The status counts hold every status of `ScheduledTaskMonitor::STATUSES`, in its order and with its zeros. The trends
 * hold one count per day of the last seven days, oldest first. `longestProblems` holds, for each of the failed and late
 * statuses with tasks, the task that has been in it the longest. The moments are ISO 8601 dates.
 *
 * @phpstan-type TaskMoment array{taskId: int, taskName: string, at: string}
 */
final class ScheduledTasksSummaryData extends Data
{
    /**
     * @param  array<string, int>  $statusCounts
     * @param  list<float>  $runsTrend
     * @param  list<float>  $failuresTrend
     * @param  array<string, TaskMoment>  $longestProblems
     * @param  TaskMoment|null  $nextRun
     * @param  TaskMoment|null  $lastFailure  The latest failure of the last seven days.
     */
    public function __construct(
        public int $monitoredCount,
        public array $statusCounts,
        public int $runsInLastDay,
        public array $runsTrend,
        public int $runsInLastWeek,
        public int $failuresInLastWeek,
        public array $failuresTrend,
        public array $longestProblems,
        public ?array $nextRun,
        public ?array $lastFailure,
    ) {}
}
