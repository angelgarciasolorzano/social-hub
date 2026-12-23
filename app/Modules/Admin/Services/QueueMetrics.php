<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\QueueJobFlowData;
use App\Modules\Admin\Data\QueueMetricsData;
use App\Modules\Admin\Models\FailedJob;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\MetricsRepository;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Laravel\Horizon\Contracts\WorkloadRepository;
use Throwable;

/**
 * The only reader of Horizon's state for the panel, from the repositories Horizon keeps in Redis: the status of its
 * master supervisors, the workload of each queue and the metrics `horizon:snapshot` stores every five minutes. A
 * queue's wait limit is the one Horizon uses to raise `LongWaitDetected`: `horizon.waits.<connection>:<queue>`,
 * 60 seconds when it is not set, none when it is 0. The failed jobs come from the database, so they are counted even
 * when Redis does not answer; any other error is reported and leaves the Horizon figures empty. The job flow is read
 * apart, on request, so a page that does not show it never asks Redis for it.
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

    /**
     * How long Horizon keeps a completed job when `horizon.trim.completed` is not set.
     */
    private const int DEFAULT_COMPLETED_WINDOW_MINUTES = 60;

    public function __construct(
        private MasterSupervisorRepository $masterSupervisorRepository,
        private WorkloadRepository $workloadRepository,
        private MetricsRepository $metricsRepository,
        private SupervisorRepository $supervisorRepository,
        private JobRepository $jobRepository,
        private QueueFactory $queueFactory,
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

        $longestWait = null;

        foreach ($queues as $queue) {
            if ($longestWait === null || $queue['waitSeconds'] > $longestWait['waitSeconds']) {
                $longestWait = $queue;
            }
        }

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
     * How the jobs move through the queue: the pending jobs of `$queueMetricsData`, the jobs each queue is running now,
     * the jobs Horizon finished in its completed window and the jobs that failed in the last hour. Null, without
     * asking Redis, when the queue's metrics were not available; null, reporting the error, when Redis fails here.
     */
    public function jobFlow(QueueMetricsData $queueMetricsData): ?QueueJobFlowData
    {
        if (! $queueMetricsData->available) {
            return null;
        }

        try {
            $processingByQueue = $this->processingByQueue();
            $completed = $this->jobRepository->countCompleted();
        } catch (Throwable $throwable) {
            report($throwable);

            return null;
        }

        $completedWindowMinutes = config()->integer('horizon.trim.completed', self::DEFAULT_COMPLETED_WINDOW_MINUTES);

        return new QueueJobFlowData(
            pending: $queueMetricsData->pendingJobs,
            processing: array_sum($processingByQueue),
            processingByQueue: $processingByQueue,
            completed: $completed,
            completedWindowMinutes: $completedWindowMinutes,
            failedInLastHour: FailedJob::query()->failedSince(CarbonImmutable::now()->subHour())->count(),
        );
    }

    /**
     * The jobs processed per minute at each snapshot `horizon:snapshot` kept, oldest first, adding up every measured
     * queue; empty when Redis does not answer. When two snapshots are more than two intervals apart, an empty point
     * (`jobsPerMinute` null) goes between them, one interval after the first, so a chart leaves a gap instead of
     * joining them. `startsDay` marks the first snapshot of a new day in the panel's timezone; the first point of the
     * series and the empty points never start one.
     *
     * @return list<array{at: CarbonImmutable, jobsPerMinute: float|null, startsDay: bool}>
     */
    public function throughputSeries(): array
    {
        try {
            $throughputByTime = [];

            foreach ($this->metricsRepository->measuredQueues() as $queue) {
                if (! \is_string($queue)) {
                    continue;
                }

                foreach ($this->metricsRepository->snapshotsForQueue($queue) as $snapshot) {
                    $snapshotFields = \is_object($snapshot) ? get_object_vars($snapshot) : [];
                    $time = $snapshotFields['time'] ?? null;
                    $throughput = $snapshotFields['throughput'] ?? null;

                    if (! is_numeric($time) || ! is_numeric($throughput)) {
                        continue;
                    }

                    $throughputByTime[(int) $time] = ($throughputByTime[(int) $time] ?? 0) + (int) $throughput;
                }
            }
        } catch (Throwable $throwable) {
            report($throwable);

            return [];
        }

        ksort($throughputByTime);

        $series = [];
        $previousTime = null;
        $timezone = config()->string('app.timezone');
        $gapSeconds = 2 * self::SNAPSHOT_INTERVAL_MINUTES * 60;

        foreach ($throughputByTime as $time => $throughput) {
            $at = CarbonImmutable::createFromTimestamp($time);

            if ($previousTime !== null && $time - $previousTime > $gapSeconds) {
                $series[] = [
                    'at' => CarbonImmutable::createFromTimestamp($previousTime + self::SNAPSHOT_INTERVAL_MINUTES * 60),
                    'jobsPerMinute' => null,
                    'startsDay' => false,
                ];
            }

            $minutes = $previousTime === null ? self::SNAPSHOT_INTERVAL_MINUTES : max(1, ($time - $previousTime) / 60);
            $series[] = [
                'at' => $at,
                'jobsPerMinute' => round($throughput / $minutes, 1),
                'startsDay' => $previousTime !== null
                    && ! CarbonImmutable::createFromTimestamp($previousTime)->setTimezone($timezone)->isSameDay($at->setTimezone($timezone)),
            ];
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

        return array_all($masterSupervisors, static fn (mixed $masterSupervisor): bool => \is_object($masterSupervisor)
            && (get_object_vars($masterSupervisor)['status'] ?? null) === 'paused')
            ? QueueMetricsData::STATUS_PAUSED
            : QueueMetricsData::STATUS_RUNNING;
    }

    /**
     * Each queue Horizon works with its pending jobs, wait, processes and wait limit.
     * Horizon declares the wait as an integer but rounds it to a float, so it is converted here.
     *
     * @return list<array{name: string, pending: int, waitSeconds: int, processes: int, waitLimitSeconds: int|null, exceedsWaitLimit: bool}>
     */
    private function queues(): array
    {
        $queues = [];

        foreach ($this->workloadRepository->get() as $workload) {
            $name = $workload['name'];
            $waitSeconds = (int) round($workload['wait']);
            $waitLimitSeconds = $this->waitLimitSeconds($name);

            $queues[] = [
                'name' => $name,
                'pending' => $workload['length'],
                'waitSeconds' => $waitSeconds,
                'processes' => $workload['processes'],
                'waitLimitSeconds' => $waitLimitSeconds,
                'exceedsWaitLimit' => $waitLimitSeconds !== null && $waitSeconds > $waitLimitSeconds,
            ];
        }

        return $queues;
    }

    /**
     * The jobs each queue is running now: the jobs reserved by a worker in every connection and queue Horizon's
     * supervisors work, added up by the queue's name as the workload gives it. A pool that works several queues
     * (`default,emails`) counts each of them, and a queue several supervisors work is counted once per connection.
     *
     * @return array<string, int>
     */
    private function processingByQueue(): array
    {
        $poolKeys = [];

        foreach ($this->supervisorRepository->all() as $supervisor) {
            $processes = \is_object($supervisor) ? (get_object_vars($supervisor)['processes'] ?? []) : [];

            foreach (\is_array($processes) ? array_keys($processes) : [] as $poolKey) {
                if (\is_string($poolKey) && str_contains($poolKey, ':')) {
                    $poolKeys[$poolKey] = true;
                }
            }
        }

        $processingByQueue = [];
        $countedQueues = [];

        foreach (array_keys($poolKeys) as $poolKey) {
            [$connection, $queueNames] = explode(':', $poolKey, 2);

            foreach (explode(',', $queueNames) as $queueName) {
                if (isset($countedQueues[$connection.':'.$queueName])) {
                    continue;
                }

                $countedQueues[$connection.':'.$queueName] = true;
                $processingByQueue[$queueName] = ($processingByQueue[$queueName] ?? 0)
                    + $this->queueFactory->connection($connection)->reservedSize($queueName);
            }
        }

        return $processingByQueue;
    }

    /**
     * The queue's wait limit from `horizon.waits`, whose keys are `<connection>:<queue>`. Horizon's workload names a
     * queue without its connection, so when several connections set a limit for a queue of that name the strictest
     * one applies; null when every limit set for it is 0, the default when none is set.
     */
    private function waitLimitSeconds(string $queue): ?int
    {
        $limits = [];

        foreach (config()->array('horizon.waits') as $key => $limit) {
            if (\is_string($key) && str_ends_with($key, ':'.$queue) && is_numeric($limit)) {
                $limits[] = (int) $limit;
            }
        }

        if ($limits === []) {
            return self::DEFAULT_WAIT_LIMIT_SECONDS;
        }

        $enabledLimits = array_filter($limits, static fn (int $limit): bool => $limit > 0);

        return $enabledLimits === [] ? null : min($enabledLimits);
    }
}
