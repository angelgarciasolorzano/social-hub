<?php

declare(strict_types=1);

use App\Modules\Admin\Data\QueueMetricsData;
use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Services\QueueMetrics;
use App\Modules\Admin\Tests\Support\HorizonRepositories;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Mockery\MockInterface;

/**
 * Fake Horizon's repositories with the given master supervisors, workload and jobs per minute.
 *
 * @param  list<object>  $masterSupervisors
 * @param  list<array{name: string, length: int, wait: int|float, processes: int}>  $workload
 */
function fakeHorizon(array $masterSupervisors, array $workload, float $jobsPerMinute = 0): void
{
    HorizonRepositories::fakeMasterSupervisors(fn (MockInterface $mock) => $mock->allows('all')->andReturn($masterSupervisors));
    HorizonRepositories::fakeWorkload(fn (MockInterface $mock) => $mock->allows('get')->andReturn($workload));
    HorizonRepositories::fakeMetrics(fn (MockInterface $mock) => $mock->allows('jobsProcessedPerMinute')->andReturn($jobsPerMinute));
}

it('reads the status, the pending jobs and the queue that waits longer than its limit', function (): void {
    config(['horizon.waits' => ['redis:default' => 60, 'redis:backups' => 300]]);
    fakeHorizon([(object) ['status' => 'running']], [
        ['name' => 'default', 'length' => 12, 'wait' => 90, 'processes' => 3],
        ['name' => 'backups', 'length' => 2, 'wait' => 120, 'processes' => 1],
    ], 40);

    $queueMetricsData = resolve(QueueMetrics::class)->current();

    expect($queueMetricsData)
        ->available->toBeTrue()
        ->status->toBe(QueueMetricsData::STATUS_RUNNING)
        ->pendingJobs->toBe(14)
        ->jobsPerMinute->toBe(40.0)
        ->longestWaitQueue->toBe('backups')
        ->longestWaitSeconds->toBe(120)
        ->longestWaitExceedsLimit->toBeFalse()
        ->and($queueMetricsData->queues[0])->toBe(['name' => 'default', 'pending' => 12, 'waitSeconds' => 90, 'processes' => 3, 'waitLimitSeconds' => 60, 'exceedsWaitLimit' => true])
        ->and($queueMetricsData->queues[1]['exceedsWaitLimit'])->toBeFalse()
        ->and($queueMetricsData->hasLongWait())->toBeTrue();
});

it('reads the wait of a queue with pending jobs, which Horizon gives as a float', function (): void {
    fakeHorizon([(object) ['status' => 'running']], [
        ['name' => 'default', 'length' => 3, 'wait' => 12.0, 'processes' => 1],
    ]);

    $queueMetricsData = resolve(QueueMetrics::class)->current();

    expect($queueMetricsData->longestWaitSeconds)->toBe(12)
        ->and($queueMetricsData->queues[0]['waitSeconds'])->toBe(12);
});

it('uses 60 seconds for a queue without a limit and none for a limit of 0', function (): void {
    config(['horizon.waits' => ['redis:silent' => 0]]);
    fakeHorizon([(object) ['status' => 'running']], [
        ['name' => 'emails', 'length' => 1, 'wait' => 61, 'processes' => 1],
        ['name' => 'silent', 'length' => 1, 'wait' => 900, 'processes' => 1],
    ]);

    $queues = resolve(QueueMetrics::class)->current()->queues;

    expect($queues[0])->toMatchArray(['waitLimitSeconds' => 60, 'exceedsWaitLimit' => true])
        ->and($queues[1])->toMatchArray(['waitLimitSeconds' => null, 'exceedsWaitLimit' => false]);
});

it('applies the strictest limit when several connections set one for a queue of the same name', function (): void {
    config(['horizon.waits' => ['redis:default' => 300, 'redis-long:default' => 120, 'redis-other:default' => 0]]);
    fakeHorizon([(object) ['status' => 'running']], [
        ['name' => 'default', 'length' => 1, 'wait' => 150, 'processes' => 1],
    ]);

    expect(resolve(QueueMetrics::class)->current()->queues[0])
        ->toMatchArray(['waitLimitSeconds' => 120, 'exceedsWaitLimit' => true]);
});

it('is paused when every master supervisor is paused and inactive without any', function (array $masterSupervisors, string $status): void {
    fakeHorizon(array_values(array_filter($masterSupervisors, is_object(...))), []);

    $queueMetricsData = resolve(QueueMetrics::class)->current();

    expect($queueMetricsData->status)->toBe($status)
        ->and($queueMetricsData->longestWaitQueue)->toBeNull()
        ->and($queueMetricsData->hasLongWait())->toBeFalse();
})->with([
    'all paused' => [[(object) ['status' => 'paused'], (object) ['status' => 'paused']], QueueMetricsData::STATUS_PAUSED],
    'one running' => [[(object) ['status' => 'paused'], (object) ['status' => 'running']], QueueMetricsData::STATUS_RUNNING],
    'none' => [[], QueueMetricsData::STATUS_INACTIVE],
]);

it('only counts the jobs that failed in the last day', function (): void {
    fakeHorizon([(object) ['status' => 'running']], []);
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();
    $failedJobFactory->count(2)->create(['failed_at' => CarbonImmutable::now()->subHours(5)]);
    $failedJobFactory->createOne(['failed_at' => CarbonImmutable::now()->subDays(2)]);

    expect(resolve(QueueMetrics::class)->current()->failedJobsInLastDay)->toBe(2);
});

it('still counts the failed jobs when Redis does not answer', function (): void {
    Exceptions::fake();
    HorizonRepositories::fakeMasterSupervisors(fn (MockInterface $mock) => $mock->allows('all')->andThrow(new RedisException('Connection refused')));
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();
    $failedJobFactory->createOne();

    $queueMetricsData = resolve(QueueMetrics::class)->current();

    expect($queueMetricsData)
        ->available->toBeFalse()
        ->status->toBeNull()
        ->queues->toBe([])
        ->jobsPerMinute->toBeNull()
        ->failedJobsInLastDay->toBe(1);
    Exceptions::assertReportedCount(1);
});

it('adds up the snapshots of every queue into jobs per minute', function (): void {
    HorizonRepositories::fakeMetrics(function (MockInterface $mock): void {
        $mock->allows('measuredQueues')->andReturn(['default', 'backups']);
        $mock->allows('snapshotsForQueue')->with('default')->andReturn([
            (object) ['throughput' => 50, 'time' => 1765702800],
            (object) ['throughput' => 100, 'time' => 1765703100],
        ]);
        $mock->allows('snapshotsForQueue')->with('backups')->andReturn([
            (object) ['throughput' => 10, 'time' => 1765703100],
            (object) ['throughput' => 30, 'time' => 1765703700],
        ]);
    });

    $series = resolve(QueueMetrics::class)->throughputSeries();

    expect(array_map(static fn (array $point): array => [$point['at']->getTimestamp(), $point['jobsPerMinute']], $series))->toBe([
        [1765702800, 10.0],
        [1765703100, 22.0],
        [1765703700, 3.0],
    ]);
});

/**
 * Fake Horizon's snapshots of one queue at the given moments, each with the given throughput.
 *
 * @param  array<int, int>  $throughputByTime
 */
function fakeSnapshots(array $throughputByTime): void
{
    $snapshots = [];

    foreach ($throughputByTime as $time => $throughput) {
        $snapshots[] = (object) ['throughput' => $throughput, 'time' => $time];
    }

    HorizonRepositories::fakeMetrics(function (MockInterface $mock) use ($snapshots): void {
        $mock->allows('measuredQueues')->andReturn(['default']);
        $mock->allows('snapshotsForQueue')->with('default')->andReturn($snapshots);
    });
}

it('joins snapshots up to two intervals apart without empty points or new days', function (): void {
    fakeSnapshots([1765702800 => 50, 1765703100 => 100, 1765703700 => 40]);

    $series = resolve(QueueMetrics::class)->throughputSeries();

    expect(array_column($series, 'jobsPerMinute'))->toBe([10.0, 20.0, 4.0])
        ->and(array_column($series, 'startsDay'))->toBe([false, false, false]);
});

it('leaves an empty point between two snapshots more than two intervals apart', function (): void {
    fakeSnapshots([1765702800 => 50, 1765703100 => 100, 1765704300 => 200]);

    $series = resolve(QueueMetrics::class)->throughputSeries();

    expect(array_map(static fn (array $point): array => [$point['at']->getTimestamp(), $point['jobsPerMinute']], $series))->toBe([
        [1765702800, 10.0],
        [1765703100, 20.0],
        [1765703400, null],
        [1765704300, 10.0],
    ]);
});

it("marks the first snapshot of each day in the panel's timezone", function (): void {
    config(['app.timezone' => 'America/Mexico_City']);
    $beforeMidnight = CarbonImmutable::parse('2026-12-21 23:55', 'America/Mexico_City')->getTimestamp();
    fakeSnapshots([$beforeMidnight => 5, $beforeMidnight + 300 => 5, $beforeMidnight + 600 => 5]);

    $series = resolve(QueueMetrics::class)->throughputSeries();

    expect(array_column($series, 'startsDay'))->toBe([false, true, false]);
});

it('has an empty throughput series when Horizon measured no queue', function (): void {
    HorizonRepositories::fakeMetrics(fn (MockInterface $mock) => $mock->allows('measuredQueues')->andReturn([]));

    expect(resolve(QueueMetrics::class)->throughputSeries())
        ->toBeEmpty();
});

it('has no throughput series when Redis does not answer', function (): void {
    Exceptions::fake();
    HorizonRepositories::fakeMetrics(fn (MockInterface $mock) => $mock->allows('measuredQueues')->andThrow(new RedisException('Connection refused')));

    expect(resolve(QueueMetrics::class)->throughputSeries())
        ->toBeEmpty();
    Exceptions::assertReportedCount(1);
});

/**
 * Fake the supervisors Horizon keeps, the jobs each connection's queue has reserved and the completed jobs Horizon
 * counts, so the job flow is read without Redis.
 *
 * @param  list<array<string, int>>  $supervisorProcesses  The process pools of each supervisor, keyed `<connection>:<queues>`.
 * @param  array<string, array<string, int>>  $reservedJobs  The reserved jobs by connection and queue.
 */
function fakeJobFlow(array $supervisorProcesses, array $reservedJobs, int $completedJobs): void
{
    $supervisors = array_map(static fn (array $processes): object => (object) ['processes' => $processes], $supervisorProcesses);
    app()->instance(SupervisorRepository::class, Mockery::mock(SupervisorRepository::class)->allows('all')->andReturn($supervisors)->getMock());
    app()->instance(JobRepository::class, Mockery::mock(JobRepository::class)->allows('countCompleted')->andReturn($completedJobs)->getMock());

    $mock = Mockery::mock(QueueFactory::class);
    $mock->allows('connection')->andReturnUsing(static function (string $connection) use ($reservedJobs): MockInterface {
        $mock = Mockery::mock(Queue::class);
        $mock->allows('reservedSize')->andReturnUsing(static fn (string $queueName): int => $reservedJobs[$connection][$queueName] ?? 0);

        return $mock;
    });
    app()->instance(QueueFactory::class, $mock);
}

it('reads the job flow: pending, running in each queue, completed and failed in the last hour', function (): void {
    fakeHorizon([(object) ['status' => 'running']], [
        ['name' => 'default', 'length' => 12, 'wait' => 10, 'processes' => 3],
        ['name' => 'emails', 'length' => 5, 'wait' => 4, 'processes' => 1],
    ]);
    fakeJobFlow(
        [['redis:default' => 3, 'redis:emails,default' => 1], ['redis:default' => 2]],
        ['redis' => ['default' => 2, 'emails' => 1]],
        1280,
    );
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();
    $failedJobFactory->createOne(['failed_at' => CarbonImmutable::now()->subMinutes(30)]);
    $failedJobFactory->createOne(['failed_at' => CarbonImmutable::now()->subHours(2)]);

    $queueMetrics = resolve(QueueMetrics::class);

    $queueJobFlowData = $queueMetrics->jobFlow($queueMetrics->current());

    expect($queueJobFlowData)
        ->not->toBeNull()
        ->pending->toBe(17)
        ->processing->toBe(3)
        ->processingByQueue->toBe(['default' => 2, 'emails' => 1])
        ->completed->toBe(1280)
        ->completedWindowMinutes->toBe(60)
        ->failedInLastHour->toBe(1);
});

it('adds up the running jobs of a queue with the same name in two connections', function (): void {
    fakeHorizon([(object) ['status' => 'running']], [
        ['name' => 'default', 'length' => 0, 'wait' => 0, 'processes' => 2],
    ]);
    fakeJobFlow([['redis:default' => 1, 'redis-long:default' => 1]], ['redis' => ['default' => 2], 'redis-long' => ['default' => 1]], 0);
    $queueMetrics = resolve(QueueMetrics::class);

    expect($queueMetrics->jobFlow($queueMetrics->current()))
        ->processingByQueue->toBe(['default' => 3])
        ->processing->toBe(3);
});

it('has no job flow, without asking Redis, when the queue metrics were not available', function (): void {
    Exceptions::fake();
    HorizonRepositories::fakeMasterSupervisors(fn (MockInterface $mock) => $mock->allows('all')->andThrow(new RedisException('Connection refused')));
    app()->instance(SupervisorRepository::class, Mockery::mock(SupervisorRepository::class)->shouldNotReceive('all')->getMock());
    $queueMetrics = resolve(QueueMetrics::class);

    expect($queueMetrics->jobFlow($queueMetrics->current()))->toBeNull();
    Exceptions::assertReportedCount(1);
});

it('has no job flow and reports the error when Redis fails while reading it', function (): void {
    Exceptions::fake();
    fakeHorizon([(object) ['status' => 'running']], [
        ['name' => 'default', 'length' => 4, 'wait' => 2, 'processes' => 1],
    ]);
    app()->instance(SupervisorRepository::class, Mockery::mock(SupervisorRepository::class)->allows('all')->andThrow(new RedisException('Connection refused'))->getMock());
    $queueMetrics = resolve(QueueMetrics::class);
    $queueMetricsData = $queueMetrics->current();

    expect($queueMetrics->jobFlow($queueMetricsData))->toBeNull()
        ->and($queueMetricsData->available)->toBeTrue()
        ->and($queueMetricsData->pendingJobs)->toBe(4);
    Exceptions::assertReportedCount(1);
});
