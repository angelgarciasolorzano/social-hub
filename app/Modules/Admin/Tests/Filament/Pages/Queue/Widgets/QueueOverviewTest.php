<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueOverview;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\HorizonRepositories;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Fake Horizon with the given status (stopped means no master supervisor), workload and jobs per minute, two jobs running in the default queue and 1,280
 * completed in the last hour.
 *
 * @param  list<array{name: string, length: int, wait: int, processes: int}>  $workload
 */
function queueOverviewHorizon(string $status, array $workload, float $jobsPerMinute = 40): void
{
    HorizonRepositories::fakeMasterSupervisors(fn (MockInterface $mock) => $mock->allows('all')->andReturn($status === 'inactive' ? [] : [(object) ['status' => $status]]));
    HorizonRepositories::fakeWorkload(fn (MockInterface $mock) => $mock->allows('get')->andReturn($workload));
    HorizonRepositories::fakeMetrics(fn (MockInterface $mock) => $mock->allows('jobsProcessedPerMinute')->andReturn($jobsPerMinute));

    app()->instance(SupervisorRepository::class, Mockery::mock(SupervisorRepository::class)->allows('all')->andReturn([(object) ['processes' => ['redis:default' => 3]]])->getMock());
    app()->instance(JobRepository::class, Mockery::mock(JobRepository::class)->allows('countCompleted')->andReturn(1280)->getMock());

    $queue = Mockery::mock(Queue::class);
    $queue->allows('reservedSize')->andReturn(2);
    app()->instance(QueueFactory::class, Mockery::mock(QueueFactory::class)->allows('connection')->andReturn($queue)->getMock());
}

/**
 * The steps of the job flow, keyed by their key, as [value, captions, is a problem, link].
 *
 * @return array<string, array{string, string, bool, string|null}>
 */
function queueOverviewFlow(): array
{
    $flowSteps = [];

    foreach ((new QueueOverview)->getFlowSteps() as $flowStep) {
        $flowSteps[$flowStep['key']] = [$flowStep['value'], implode(' · ', $flowStep['captions']), $flowStep['isProblem'], $flowStep['url']];
    }

    return $flowSteps;
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    config(['horizon.waits' => ['redis:default' => 60], 'horizon.silenced' => [], 'horizon.silenced_tags' => []]);
});

it('shows the status once with its processes and queues, then the job flow', function (): void {
    queueOverviewHorizon('running', [
        ['name' => 'default', 'length' => 12, 'wait' => 90, 'processes' => 3],
        ['name' => 'backups', 'length' => 0, 'wait' => 0, 'processes' => 1],
    ]);
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();
    $failedJobFactory->createOne(['failed_at' => CarbonImmutable::now()->subMinutes(20)]);
    $failedJobFactory->createOne(['failed_at' => CarbonImmutable::now()->subHours(3)]);

    $queueOverview = new QueueOverview;

    expect($queueOverview->getStatus())->toMatchArray(['label' => 'Running', 'tone' => 'success'])
        ->and($queueOverview->getContext())->toBe('4 processes in 2 queues')
        ->and(queueOverviewFlow())->toBe([
            'pending' => ['12', 'in 2 queues · longest wait 1 min 30 s', false, null],
            'processing' => ['2', 'of 4 processes', false, null],
            'completed' => ['1,280', 'last hour · 40/min', false, null],
            'failed' => ['1', 'last hour', true, '#failed-jobs'],
        ]);

    $html = Livewire::test(QueueOverview::class)->html();

    expect(substr_count($html, 'Running'))->toBe(1)
        ->and($html)->toContain('href="#failed-jobs"', 'See below');
});

it('keeps the failed step neutral and without a link when nothing failed in the last hour', function (): void {
    queueOverviewHorizon('running', [['name' => 'default', 'length' => 0, 'wait' => 0, 'processes' => 1]]);

    expect(queueOverviewFlow()['failed'])->toBe(['0', 'last hour', false, null])
        ->and(queueOverviewFlow()['pending'][1])->toBe('in 1 queue');
});

it('says the completed jobs leave out the ones Horizon silences', function (string $silencedSetting, string $silenced): void {
    config([$silencedSetting => [$silenced]]);
    queueOverviewHorizon('running', [['name' => 'default', 'length' => 0, 'wait' => 0, 'processes' => 1]]);

    expect(queueOverviewFlow()['completed'])->toBe(['1,280', 'last hour · 40/min · silenced jobs not counted', false, null]);
})->with([
    'silenced jobs' => ['horizon.silenced', 'App\\Jobs\\QuietJob'],
    'silenced tags' => ['horizon.silenced_tags', 'quiet'],
]);

it('says what to do when Horizon is paused or stopped', function (string $status, string $label, string $tone, string $context): void {
    queueOverviewHorizon($status, [['name' => 'default', 'length' => 7, 'wait' => 30, 'processes' => 0]]);

    $queueOverview = new QueueOverview;

    expect($queueOverview->getStatus())->toMatchArray(['label' => $label, 'tone' => $tone])
        ->and($queueOverview->getContext())->toBe($context);
})->with([
    'paused' => ['paused', 'Paused', 'warning', 'Horizon is paused and takes no new jobs; 7 jobs are waiting. Resume it with php artisan horizon:continue.'],
    'stopped' => ['inactive', 'Stopped', 'danger', "Horizon is not processing jobs; 7 jobs are waiting. Start it with php artisan horizon or check the server's supervisor."],
]);

it('says Redis does not answer and shows no flow instead of zeros', function (): void {
    Exceptions::fake();
    HorizonRepositories::fakeMasterSupervisors(fn (MockInterface $mock) => $mock->allows('all')->andThrow(new RedisException('Connection refused')));

    $queueOverview = new QueueOverview;

    expect($queueOverview->getStatus())->toMatchArray(['label' => 'No connection', 'tone' => 'gray'])
        ->and($queueOverview->getContext())->toStartWith('Redis is not answering')
        ->and($queueOverview->getFlowSteps())
        ->toBeEmpty();

    Livewire::test(QueueOverview::class)->assertDontSeeText(['Pending', 'Completed']);
});

it('is hidden without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin);

    expect(QueueOverview::canView())->toBeFalse();
});
