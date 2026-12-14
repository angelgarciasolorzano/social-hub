<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\QueueMetricsData;
use App\Modules\Admin\Models\FailedJob;
use Carbon\CarbonImmutable;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\MetricsRepository;
use Laravel\Horizon\Contracts\WorkloadRepository;
use Throwable;

/**
 * The only reader of Horizon's state for the panel, from the repositories Horizon keeps in Redis: the status of its
 * master supervisors, the workload of each queue and the metrics `horizon:snapshot` stores every five minutes. A
 * queue's wait limit is the one Horizon uses to raise `LongWaitDetected`: `horizon.waits.<connection>:<queue>`,
 * 60 seconds when it is not set, none when it is 0. The failed jobs come from the database, so they are counted even
 * when Redis does not answer; any other error is reported and leaves the Horizon figures empty.
 */
final readonly class QueueMetrics
{
    /**
     * The wait, in seconds, after which Horizon considers a queue's wait long when its limit is not set.
     */
    public const int DEFAULT_WAIT_LIMIT_SECONDS = 60;

    /**
     * How often `horizon:snapshot` runs, used to turn the first snapshot's throughput into jobs per minute.
     */
    private const int SNAPSHOT_INTERVAL_MINUTES = 5;

    public function __construct(
        private MasterSupervisorRepository $masterSupervisorRepository,
        private WorkloadRepository $workloadRepository,
        private MetricsRepository $metricsRepository,
    ) {}

    /**
     * The queue's state now.
     */
    public function current(): QueueMetricsData
    {
        $failedJobsInLastDay = FailedJob::query()->failedSince(CarbonImmutable::now()->subDay())->count();

        try {
            $status = $this->status();
            $queues = $this->queues();
            $jobsPerMinute = (float) $this->metricsRepository->jobsProcessedPerMinute();
        } catch (Throwable $throwable) {
            report($throwable);

            return new QueueMetricsData(
                available: false,
                status: null,
                queues: [],
                pendingJobs: 0,
                jobsPerMinute: null,
                longestWaitQueue: null,
                longestWaitSeconds: null,
                longestWaitExceedsLimit: false,
                failedJobsInLastDay: $failedJobsInLastDay,
            );
        }

        $longestWait = array_reduce(
            $queues,
            static fn (?array $longest, array $queue): array => $longest === null || $queue['waitSeconds'] > $longest['waitSeconds'] ? $queue : $longest,
        );

        return new QueueMetricsData(
            available: true,
            status: $status,
            queues: $queues,
            pendingJobs: array_sum(array_column($queues, 'pending')),
            jobsPerMinute: $jobsPerMinute,
            longestWaitQueue: $longestWait['name'] ?? null,
            longestWaitSeconds: $longestWait['waitSeconds'] ?? null,
            longestWaitExceedsLimit: $longestWait['exceedsWaitLimit'] ?? false,
            failedJobsInLastDay: $failedJobsInLastDay,
        );
    }

    /**
     * The jobs processed per minute at each snapshot `horizon:snapshot` kept, oldest first, adding up every measured
     * queue; empty when Redis does not answer.
     *
     * @return list<array{at: CarbonImmutable, jobsPerMinute: float}>
     */
    public function throughputSeries(): array
    {
        try {
            $throughputByTime = [];

            foreach ($this->metricsRepository->measuredQueues() as $queue) {
                foreach ($this->metricsRepository->snapshotsForQueue($queue) as $snapshot) {
                    $time = (int) ($snapshot->time ?? 0);
                    $throughputByTime[$time] = ($throughputByTime[$time] ?? 0) + (int) ($snapshot->throughput ?? 0);
                }
            }
        } catch (Throwable $throwable) {
            report($throwable);

            return [];
        }

        ksort($throughputByTime);

        $series = [];
        $previousTime = null;

        foreach ($throughputByTime as $time => $throughput) {
            $minutes = $previousTime === null ? self::SNAPSHOT_INTERVAL_MINUTES : max(1, ($time - $previousTime) / 60);
            $series[] = ['at' => CarbonImmutable::createFromTimestamp($time), 'jobsPerMinute' => round($throughput / $minutes, 1)];
            $previousTime = $time;
        }

        return $series;
    }

    /**
     * Running while a master supervisor is not paused, paused when all of them are, inactive when there are none.
     *
     * @return QueueMetricsData::STATUS_*
     */
    private function status(): string
    {
        $masterSupervisors = $this->masterSupervisorRepository->all();

        if ($masterSupervisors === []) {
            return QueueMetricsData::STATUS_INACTIVE;
        }

        return array_all($masterSupervisors, static fn (object $masterSupervisor): bool => ($masterSupervisor->status ?? null) === 'paused')
            ? QueueMetricsData::STATUS_PAUSED
            : QueueMetricsData::STATUS_RUNNING;
    }

    /**
     * Each queue Horizon works with its pending jobs, wait, processes and wait limit.
     *
     * @return list<array{name: string, pending: int, waitSeconds: int, processes: int, waitLimitSeconds: int|null, exceedsWaitLimit: bool}>
     */
    private function queues(): array
    {
        $queues = [];

        foreach ($this->workloadRepository->get() as $workload) {
            $name = (string) $workload['name'];
            $waitSeconds = (int) $workload['wait'];
            $waitLimitSeconds = $this->waitLimitSeconds($name);

            $queues[] = [
                'name' => $name,
                'pending' => (int) $workload['length'],
                'waitSeconds' => $waitSeconds,
                'processes' => (int) $workload['processes'],
                'waitLimitSeconds' => $waitLimitSeconds,
                'exceedsWaitLimit' => $waitLimitSeconds !== null && $waitSeconds > $waitLimitSeconds,
            ];
        }

        return $queues;
    }

    /**
     * The queue's wait limit from `horizon.waits`, whose keys are `<connection>:<queue>`; null when it is 0.
     */
    private function waitLimitSeconds(string $queue): ?int
    {
        foreach (config()->array('horizon.waits') as $key => $limit) {
            if (\is_string($key) && str_ends_with($key, ':'.$queue) && is_numeric($limit)) {
                return (int) $limit === 0 ? null : (int) $limit;
            }
        }

        return self::DEFAULT_WAIT_LIMIT_SECONDS;
    }
}
