<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueOverview;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\MetricsRepository;
use Laravel\Horizon\Contracts\WorkloadRepository;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Fake Horizon running with the given workload and jobs per minute.
 *
 * @param  list<array{name: string, length: int, wait: int, processes: int}>  $workload
 */
function queueOverviewHorizon(array $workload, float $jobsPerMinute): void
{
    test()->mock(MasterSupervisorRepository::class, fn (MockInterface $mock) => $mock->allows('all')->andReturn([(object) ['status' => 'running']]));
    test()->mock(WorkloadRepository::class, fn (MockInterface $mock) => $mock->allows('get')->andReturn($workload));
    test()->mock(MetricsRepository::class, fn (MockInterface $mock) => $mock->allows('jobsProcessedPerMinute')->andReturn($jobsPerMinute));
}

/**
 * The cards of the overview, keyed by their key, as [value, caption, footer text, footer tone].
 *
 * @return array<string, array{string, string, string, string}>
 */
function queueOverviewCards(): array
{
    $cards = [];

    foreach ((new QueueOverview)->getIndicators() as $indicator) {
        $cards[$indicator['key']] = [$indicator['value'], $indicator['caption'], $indicator['footer']['text'], $indicator['footer']['tone']];
    }

    return $cards;
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    config(['horizon.waits' => ['redis:default' => 60]]);
});

it('shows the status, the pending jobs, the long wait, the jobs per minute and the failures', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    queueOverviewHorizon([
        ['name' => 'default', 'length' => 12, 'wait' => 90, 'processes' => 3],
        ['name' => 'backups', 'length' => 0, 'wait' => 0, 'processes' => 1],
    ], 40);
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();
    $failedJobFactory->count(2)->create();

    expect(queueOverviewCards())->toBe([
        'status' => ['Running', 'Status of its supervisors', 'Running', 'success'],
        'pending' => ['12', 'In every queue', '2 queues', 'gray'],
        'wait' => ['1 min 30 s', 'In the default queue', 'Over its limit of 60 s', 'warning'],
        'throughput' => ['40', 'Since the last snapshot', 'Horizon saves a snapshot every five minutes', 'gray'],
        'failed' => ['2', 'In the last 24 hours', '2 jobs failed', 'danger'],
    ]);

    Livewire::test(QueueOverview::class)
        ->assertSeeText(['Overview', 'Horizon', 'Pending jobs', 'Longest wait', 'Jobs per minute', 'Failed jobs']);
});

it('keeps the wait and the failures neutral when nothing is wrong', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    queueOverviewHorizon([['name' => 'default', 'length' => 1, 'wait' => 5, 'processes' => 1]], 3);

    $cards = queueOverviewCards();

    expect($cards['wait'])->toBe(['5 s', 'In the default queue', 'Within its limit', 'gray'])
        ->and($cards['failed'])->toBe(['0', 'In the last 24 hours', 'No failures', 'gray']);
});

it('says Horizon is not available and still counts the failures when Redis does not answer', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    Exceptions::fake();
    test()->mock(MasterSupervisorRepository::class, fn (MockInterface $mock) => $mock->allows('all')->andThrow(new RedisException('Connection refused')));
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();
    $failedJobFactory->createOne();

    expect(queueOverviewCards())->toBe([
        'status' => ['Not available', 'Status of its supervisors', 'Not available', 'warning'],
        'pending' => ['—', 'In every queue', 'Not available', 'warning'],
        'wait' => ['—', 'No jobs waiting', 'Not available', 'warning'],
        'throughput' => ['—', 'Since the last snapshot', 'Not available', 'warning'],
        'failed' => ['1', 'In the last 24 hours', '1 job failed', 'danger'],
    ]);
});

it('is hidden without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin);

    expect(QueueOverview::canView())->toBeFalse();
});
