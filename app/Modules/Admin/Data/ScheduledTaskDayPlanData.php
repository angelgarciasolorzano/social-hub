<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use App\Modules\Admin\Enums\ScheduledTaskRunSlotStatus;
use Spatie\LaravelData\Data;

/**
 * Today's plan of the scheduled tasks, from midnight to midnight in the application time. Each task has one mark per
 * due time; a frequent task has one mark per hour instead, with the runs that ended in it. The status of a mark is
 * null when the task is not due yet.
 *
 * @phpstan-type PlanMark array{at: string, status: ScheduledTaskRunSlotStatus|null, runs: int|null}
 * @phpstan-type PlannedTask array{id: int, name: string, marks: list<PlanMark>}
 */
final class ScheduledTaskDayPlanData extends Data
{
    /**
     * @param  list<PlannedTask>  $tasks  Ordered by their first due time.
     * @param  list<PlannedTask>  $frequentTasks  Ordered by name.
     */
    public function __construct(
        public string $startsAt,
        public string $endsAt,
        public string $now,
        public array $tasks,
        public array $frequentTasks,
    ) {}
}
