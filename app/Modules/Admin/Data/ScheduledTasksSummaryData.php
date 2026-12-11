<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use Spatie\LaravelData\Data;

/**
 * The totals of the scheduled tasks page's overview: how many tasks are monitored and how they ran.
 * The trends hold one count per day of the last seven days, oldest first.
 */
final class ScheduledTasksSummaryData extends Data
{
    /**
     * @param  list<float>  $runsTrend
     * @param  list<float>  $failuresTrend
     */
    public function __construct(
        public int $monitoredCount,
        public int $neverRanCount,
        public int $runsInLastDay,
        public array $runsTrend,
        public int $failuresInLastWeek,
        public int $failedTaskCount,
        public array $failuresTrend,
        public int $lateCount,
        public ?string $nextTaskName,
        public ?string $nextRunAt,
    ) {}
}
