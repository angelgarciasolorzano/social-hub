<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use Spatie\LaravelData\Data;

/**
 * How the jobs move through the queue now: the jobs waiting in every queue, the jobs a worker has taken and is still
 * running, the jobs Horizon finished within its completed window (`horizon.trim.completed`) and the jobs that failed
 * in the last hour. The running jobs are also kept per queue, by the queue's name as Horizon's workload gives it.
 */
final class QueueJobFlowData extends Data
{
    /**
     * @param  array<string, int>  $processingByQueue
     */
    public function __construct(
        public int $pending,
        public int $processing,
        public array $processingByQueue,
        public int $completed,
        public int $completedWindowMinutes,
        public int $failedInLastHour,
    ) {}
}
