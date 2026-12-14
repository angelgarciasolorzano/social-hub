<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueWorkloadTable;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\MetricsRepository;
use Laravel\Horizon\Contracts\WorkloadRepository;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Fake Horizon running with the given workload.
 *
 * @param  list<array{name: string, length: int, wait: int, processes: int}>  $workload
 */
function queueWorkloadHorizon(array $workload): void
{
    test()->mock(MasterSupervisorRepository::class, fn (MockInterface $mock) => $mock->allows('all')->andReturn([(object) ['status' => 'running']]));
    test()->mock(WorkloadRepository::class, fn (MockInterface $mock) => $mock->allows('get')->andReturn($workload));
    test()->mock(MetricsRepository::class, fn (MockInterface $mock) => $mock->allows('jobsProcessedPerMinute')->andReturn(0.0));
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    config(['horizon.waits' => ['redis:default' => 60, 'redis:silent' => 0]]);
});

it('shows one row per queue with its pending jobs, wait, processes and limit', function (): void {
    queueWorkloadHorizon([
        ['name' => 'default', 'length' => 12, 'wait' => 90, 'processes' => 3],
        ['name' => 'silent', 'length' => 2, 'wait' => 5, 'processes' => 1],
    ]);

    $testable = Livewire::test(QueueWorkloadTable::class)
        ->assertSeeText(['Queues', 'default', '12', '1 min 30 s', '1 min', 'silent', '5 s', 'No limit']);

    expect(array_keys($testable->instance()->getTableRecords()->all()))->toBe(['default', 'silent']);
});

it('shows the empty state without queues', function (): void {
    queueWorkloadHorizon([]);

    Livewire::test(QueueWorkloadTable::class)
        ->assertSeeText(['No queues', 'Horizon is not working any queue right now.']);
});

it('says Horizon is not available when Redis does not answer', function (): void {
    Exceptions::fake();
    test()->mock(MasterSupervisorRepository::class, fn (MockInterface $mock) => $mock->allows('all')->andThrow(new RedisException('Connection refused')));

    Livewire::test(QueueWorkloadTable::class)
        ->assertSeeText(['Horizon is not available', 'The failed jobs are still up to date.']);
});
