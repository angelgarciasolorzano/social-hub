<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueWorkloadList;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\HorizonRepositories;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Contracts\Queue\Queue;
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
function queueListHorizon(array $workload, array $runningJobs = []): void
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

/**
 * The strips the widget builds for the faked workload.
 *
 * @return list<array{name: string, tone: string, toneLabel: string, waitText: string, hasNoWait: bool, limitText: string, percent: int|null, figures: list<array{label: string, value: string, isZero: bool}>}>
 */
function queueListStrips(): array
{
    $component = Livewire::test(QueueWorkloadList::class)->instance();

    throw_unless($component instanceof QueueWorkloadList, LogicException::class, 'The widget must be the queue list.');

    return $component->getQueues();
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    config(['horizon.waits' => ['redis:default' => 60, 'redis:notifications' => 60, 'redis:backups' => 60, 'redis:silent' => 0]]);
});

it('lists the queues from the most urgent, each with its dot, its wait against the limit and its figures', function (): void {
    queueListHorizon([
        ['name' => 'default', 'length' => 12, 'wait' => 12, 'processes' => 2],
        ['name' => 'silent', 'length' => 2, 'wait' => 3, 'processes' => 1],
        ['name' => 'notifications', 'length' => 9, 'wait' => 50, 'processes' => 1],
        ['name' => 'backups', 'length' => 28, 'wait' => 95, 'processes' => 1],
    ], ['backups' => 1, 'default' => 2]);

    Livewire::test(QueueWorkloadList::class)
        ->assertSeeHtmlInOrder([
            'data-queue-name="backups"', 'data-queue-tone="over"', 'Over its limit:', '1 min 35 s · over its limit', 'limit 1 min', 'width: 100%', 'pending', '28', 'in progress', '1', 'processes', '1',
            'data-queue-name="notifications"', 'data-queue-tone="near"', '50 s', 'limit 1 min', 'width: 83%',
            'data-queue-name="default"', 'data-queue-tone="within"', '12 s', 'limit 1 min', 'width: 20%', 'pending', '12', 'in progress', '2', 'processes', '2',
            'data-queue-name="silent"', 'data-queue-tone="none"', 'No limit:', '3 s', 'no limit',
        ]);
});

it('says there is no wait instead of drawing a bar, and fades the zeros', function (): void {
    queueListHorizon([['name' => 'default', 'length' => 0, 'wait' => 0, 'processes' => 1]]);

    $strips = queueListStrips();

    expect($strips)->toHaveCount(1)
        ->and($strips[0]['tone'])->toBe('within')
        ->and($strips[0]['waitText'])->toBe('No wait')
        ->and($strips[0]['percent'])->toBe(0)
        ->and(array_column($strips[0]['figures'], 'isZero'))->toBe([true, true, false]);

    Livewire::test(QueueWorkloadList::class)
        ->assertSeeText(['No wait', 'limit 1 min'])
        ->assertDontSeeHtml('data-queue-bar');
});

it('turns amber only past the near share and keeps a short wait visible', function (int $waitSeconds, string $tone, int $percent): void {
    queueListHorizon([['name' => 'default', 'length' => 1, 'wait' => $waitSeconds, 'processes' => 1]]);

    expect(queueListStrips()[0])->toMatchArray(['tone' => $tone, 'percent' => $percent]);
})->with([
    'a second' => [1, 'within', 3],
    'exactly at the near share' => [45, 'within', 75],
    'past the near share' => [46, 'near', 77],
]);

it('keeps two strips for queues of the same name on different connections', function (): void {
    queueListHorizon([
        ['name' => 'default', 'length' => 3, 'wait' => 10, 'processes' => 1],
        ['name' => 'default', 'length' => 7, 'wait' => 20, 'processes' => 2],
    ]);

    expect(array_column(queueListStrips(), 'waitText'))->toBe(['20 s', '10 s']);
});

it('shows the empty state without queues', function (): void {
    queueListHorizon([]);

    Livewire::test(QueueWorkloadList::class)
        ->assertSeeHtml('data-queue-list-empty')
        ->assertSeeText(['No queues', 'Horizon is not working any queue right now.']);
});

it('says Horizon is not available when Redis does not answer', function (): void {
    Exceptions::fake();
    HorizonRepositories::fakeMasterSupervisors(fn (MockInterface $mock) => $mock->allows('all')->andThrow(new RedisException('Connection refused')));

    Livewire::test(QueueWorkloadList::class)
        ->assertSeeText(['Horizon is not available', 'The failed jobs are still up to date.'])
        ->assertDontSeeHtml('data-queue-name');
});

it('is hidden without the monitoring view', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin);

    expect(QueueWorkloadList::canView())->toBeFalse();
});
