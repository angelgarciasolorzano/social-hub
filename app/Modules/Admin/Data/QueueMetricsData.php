<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use Spatie\LaravelData\Data;

/**
 * The state of the queue as the panel shows it: whether Horizon is running, the jobs waiting in each queue and how
 * long they wait, the jobs processed per minute and the jobs that failed in the last day. When Horizon's Redis does
 * not answer, `available` is false, every Horizon figure is empty and only the failed jobs, read from the database,
 * are counted.
 */
final class QueueMetricsData extends Data
{
    public const string STATUS_RUNNING = 'running';

    public const string STATUS_PAUSED = 'paused';

    public const string STATUS_INACTIVE = 'inactive';

    /**
     * @param  self::STATUS_*|null  $status
     * @param  list<array{name: string, pending: int, waitSeconds: int, processes: int, waitLimitSeconds: int|null, exceedsWaitLimit: bool}>  $queues
     */
    public function __construct(
        public bool $available,
        public ?string $status,
        public array $queues,
        public int $pendingJobs,
        public ?float $jobsPerMinute,
        public ?string $longestWaitQueue,
        public ?int $longestWaitSeconds,
        public bool $longestWaitExceedsLimit,
        public int $failedJobsInLastDay,
    ) {}

    /**
     * Whether some queue waits longer than its limit.
     */
    public function hasLongWait(): bool
    {
        return array_any($this->queues, static fn (array $queue): bool => $queue['exceedsWaitLimit']);
    }
}
