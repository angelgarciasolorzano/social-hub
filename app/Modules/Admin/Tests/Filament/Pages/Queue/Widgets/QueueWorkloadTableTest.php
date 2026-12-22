<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueWorkloadTable;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use App\Modules\Admin\Tests\Support\HorizonRepositories;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Fake Horizon running with the given workload and, in each queue of the redis connection, the given jobs running.
 *
 * @param  list<array{name: string, length: int, wait: int, processes: int}>  $workload
 * @param  array<string, int>  $runningJobs
 */
function queueWorkloadHorizon(array $workload, array $runningJobs = []): void
{
    HorizonRepositories::fakeMasterSupervisors(fn (MockInterface $mock) => $mock->allows('all')->andReturn([(object) ['status' => 'running']]));
    HorizonRepositories::fakeWorkload(fn (MockInterface $mock) => $mock->allows('get')->andReturn($workload));
    HorizonRepositories::fakeMetrics(fn (MockInterface $mock) => $mock->allows('jobsProcessedPerMinute')->andReturn(0.0));

    $processes = ['redis:'.implode(',', array_unique(array_column($workload, 'name'))) => 1];
    app()->instance(SupervisorRepository::class, Mockery::mock(SupervisorRepository::class)->allows('all')->andReturn([(object) ['processes' => $processes]])->getMock());
    app()->instance(JobRepository::class, Mockery::mock(JobRepository::class)->allows('countCompleted')->andReturn(0)->getMock());

    $queue = Mockery::mock(Queue::class);
    $queue->allows('reservedSize')->andReturnUsing(static fn (string $queueName): int => $runningJobs[$queueName] ?? 0);
    app()->instance(QueueFactory::class, Mockery::mock(QueueFactory::class)->allows('connection')->andReturn($queue)->getMock());
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    config(['horizon.waits' => ['redis:default' => 60, 'redis:silent' => 0]]);
});

it('shows one row per queue with its pending and running jobs, its wait against the limit and its processes', function (): void {
    queueWorkloadHorizon([
        ['name' => 'default', 'length' => 12, 'wait' => 90, 'processes' => 3],
        ['name' => 'silent', 'length' => 2, 'wait' => 5, 'processes' => 1],
    ], ['default' => 2]);

    $testable = Livewire::test(QueueWorkloadTable::class)
        ->assertSeeText(['Queues', 'In progress', 'Wait / limit', 'default', '12', '1 min 30 s / 1 min', 'Over its limit', 'silent', '5 s · no limit'])
        ->assertSeeHtml(['data-wait-over-limit="true"', 'data-wait-tone="over"', 'style="width: 100%"'])
        ->assertDontSeeHtml('data-single-queue');

    $records = FilamentTableRecords::table($testable)->getTableRecords();

    throw_unless($records instanceof Collection, LogicException::class, 'The queues must not be paginated.');

    expect($records->keys()->all())->toBe(['queue-0', 'queue-1'])
        ->and($records->pluck('processing')->all())->toBe([2, 0]);
});

it('keeps two rows for queues of the same name on different connections', function (): void {
    queueWorkloadHorizon([
        ['name' => 'default', 'length' => 3, 'wait' => 10, 'processes' => 1],
        ['name' => 'default', 'length' => 7, 'wait' => 20, 'processes' => 2],
    ]);

    $testable = Livewire::test(QueueWorkloadTable::class)
        ->assertSeeText(['10 s / 1 min', '20 s / 1 min']);

    expect(FilamentTableRecords::table($testable)->getTableRecords())->toHaveCount(2);
});

it('shows a single queue as a table of one row with every column', function (): void {
    queueWorkloadHorizon([['name' => 'default', 'length' => 4, 'wait' => 30, 'processes' => 2]], ['default' => 1]);

    $testable = Livewire::test(QueueWorkloadTable::class);

    $testable->assertSeeTextInOrder(['Queue', 'Pending', 'In progress', 'Wait / limit', 'Processes', 'default', '4', '1', '30 s / 1 min', '2'])
        ->assertSeeHtml(['data-wait-tone="within"', 'style="width: 50%"'])
        ->assertDontSeeHtml('data-single-queue')
        ->assertDontSeeText(['30 s of 1 min', 'Over its limit']);

    expect(FilamentTableRecords::table($testable)->getTableRecords())->toHaveCount(1);
});

it('colors the wait bar by how close the wait is to the limit', function (int $waitSeconds, string $tone, string $width): void {
    queueWorkloadHorizon([['name' => 'default', 'length' => 1, 'wait' => $waitSeconds, 'processes' => 1], ['name' => 'silent', 'length' => 0, 'wait' => 0, 'processes' => 1]]);

    Livewire::test(QueueWorkloadTable::class)
        ->assertSeeHtml(['data-wait-tone="'.$tone.'"', 'style="width: '.$width.'"']);
})->with([
    'no wait yet, still a visible bar' => [0, 'within', '3%'],
    'exactly at the near share' => [45, 'within', '75%'],
    'past the near share' => [46, 'near', '77%'],
    'over the limit' => [90, 'over', '100%'],
]);

it('draws no bar for a queue without a limit', function (): void {
    queueWorkloadHorizon([['name' => 'silent', 'length' => 2, 'wait' => 5, 'processes' => 1], ['name' => 'silent', 'length' => 0, 'wait' => 0, 'processes' => 1]]);

    Livewire::test(QueueWorkloadTable::class)
        ->assertSeeHtml('data-wait-tone="none"')
        ->assertDontSeeHtml('style="width:');
});

it('shows the empty state without queues', function (): void {
    queueWorkloadHorizon([]);

    Livewire::test(QueueWorkloadTable::class)
        ->assertSeeText(['No queues', 'Horizon is not working any queue right now.']);
});

it('says Horizon is not available when Redis does not answer', function (): void {
    Exceptions::fake();
    HorizonRepositories::fakeMasterSupervisors(fn (MockInterface $mock) => $mock->allows('all')->andThrow(new RedisException('Connection refused')));

    Livewire::test(QueueWorkloadTable::class)
        ->assertSeeText(['Horizon is not available', 'The failed jobs are still up to date.']);
});
