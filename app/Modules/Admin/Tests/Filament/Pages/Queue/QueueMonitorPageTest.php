<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Queue\QueueMonitor;
use App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueOverview;
use App\Modules\Admin\Jobs\RunBackupCleanup;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use App\Modules\Admin\Tests\Support\HorizonRepositories;
use Carbon\CarbonImmutable;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Store a failure of the given job on the given queue, the given hours ago.
 *
 * @param  class-string  $jobClass
 */
function queuePageFailedJob(string $jobClass, string $queue, int $hoursAgo = 1): FailedJob
{
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();

    return $failedJobFactory->forJob($jobClass, $queue)->createOne(['failed_at' => CarbonImmutable::now()->subHours($hoursAgo)]);
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    HorizonRepositories::fakeMasterSupervisors(fn (MockInterface $mock) => $mock->allows('all')->andReturn([(object) ['status' => 'running']]));
    HorizonRepositories::fakeWorkload(fn (MockInterface $mock) => $mock->allows('get')->andReturn([['name' => 'default', 'length' => 4, 'wait' => 12, 'processes' => 2]]));
    HorizonRepositories::fakeMetrics(function (MockInterface $mock): void {
        $mock->allows('jobsProcessedPerMinute')->andReturn(15.0);
        $mock->allows('measuredQueues')->andReturn([]);
    });
    app()->instance(SupervisorRepository::class, Mockery::mock(SupervisorRepository::class)->allows('all')->andReturn([(object) ['processes' => ['redis:default' => 2]]])->getMock());
    app()->instance(JobRepository::class, Mockery::mock(JobRepository::class)->allows('countCompleted')->andReturn(900)->getMock());

    $queue = Mockery::mock(Queue::class);
    $queue->allows('reservedSize')->andReturn(1);
    app()->instance(QueueFactory::class, Mockery::mock(QueueFactory::class)->allows('connection')->andReturn($queue)->getMock());
});

it('shows the queue page in the navigation and lists the failed jobs to a monitoring reader', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    queuePageFailedJob(RunDatabaseBackup::class, 'backups');

    $this->get(QueueMonitor::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeHtml('/admin/queue')
        ->assertSeeText(['Queue', 'Failed jobs', 'RunDatabaseBackup', 'App\Modules\Admin\Jobs', 'backups'])
        ->assertSeeText('RuntimeException: The backup could not be written to the disk.')
        ->assertDontSeeText('Stack trace');
});

it('forbids the queue page and hides it from the navigation without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    expect(QueueMonitor::canAccess())->toBeFalse();

    $this->get(QueueMonitor::getUrl(isAbsolute: false))->assertForbidden();
});

it('lists the failed jobs newest first and narrows them by queue, job, period and search', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $failedJob = queuePageFailedJob(RunDatabaseBackup::class, 'backups', 2);
    $recentCleanup = queuePageFailedJob(RunBackupCleanup::class, 'default', 1);
    $oldBackup = queuePageFailedJob(RunDatabaseBackup::class, 'default', 72);

    $testable = Livewire::test(QueueMonitor::class);

    expect(FilamentTableRecords::shownKeys($testable, FailedJob::class))
        ->toBe(array_map(FilamentTableRecords::recordKey(...), [$recentCleanup, $failedJob, $oldBackup]));

    $testable->__call('filterTable', ['queue', 'default']);
    expect(FilamentTableRecords::shownKeys($testable, FailedJob::class))
        ->toBe(array_map(FilamentTableRecords::recordKey(...), [$recentCleanup, $oldBackup]));

    $testable->__call('removeTableFilters', []);
    $testable->__call('filterTable', ['job', RunDatabaseBackup::class]);

    expect(FilamentTableRecords::shownKeys($testable, FailedJob::class))
        ->toBe(array_map(FilamentTableRecords::recordKey(...), [$failedJob, $oldBackup]));

    $testable->__call('removeTableFilters', []);
    $testable->__call('filterTable', ['period', 'day']);

    expect(FilamentTableRecords::shownKeys($testable, FailedJob::class))
        ->toBe(array_map(FilamentTableRecords::recordKey(...), [$recentCleanup, $failedJob]));

    $testable->__call('removeTableFilters', []);
    $testable->__call('searchTable', ['BackupCleanup']);

    expect(FilamentTableRecords::shownKeys($testable, FailedJob::class))
        ->toBe([FilamentTableRecords::recordKey($recentCleanup)]);
});

it('offers the queues and the jobs that failed as filter options', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    queuePageFailedJob(RunDatabaseBackup::class, 'backups');
    queuePageFailedJob(RunBackupCleanup::class, 'default');
    queuePageFailedJob(RunDatabaseBackup::class, 'default');

    $table = FilamentTableRecords::table(Livewire::test(QueueMonitor::class))->getTable();
    $queueFilter = $table->getFilter('queue');
    $jobFilter = $table->getFilter('job');

    throw_unless($queueFilter instanceof SelectFilter && $jobFilter instanceof SelectFilter, LogicException::class, 'The queue and job filters must be select filters.');

    expect($queueFilter->getOptions())->toBe(['backups' => 'backups', 'default' => 'default'])
        ->and($jobFilter->getOptions())->toBe([
            RunBackupCleanup::class => 'RunBackupCleanup',
            RunDatabaseBackup::class => 'RunDatabaseBackup',
        ]);
});

it('keeps the job filter and the search working with a payload that is not JSON', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $failedJob = queuePageFailedJob(RunDatabaseBackup::class, 'backups');
    $brokenFailure = queuePageFailedJob(RunDatabaseBackup::class, 'default');
    $brokenFailure->forceFill(['payload' => '{not json'])->save();

    $testable = Livewire::test(QueueMonitor::class);
    $jobFilter = FilamentTableRecords::table($testable)->getTable()->getFilter('job');

    throw_unless($jobFilter instanceof SelectFilter, LogicException::class, 'The job filter must be a select filter.');

    expect($jobFilter->getOptions())->toBe([RunDatabaseBackup::class => 'RunDatabaseBackup']);

    $testable->__call('searchTable', ['DatabaseBackup']);

    expect(FilamentTableRecords::shownKeys($testable, FailedJob::class))->toBe([FilamentTableRecords::recordKey($failedJob)]);

    $testable->__call('searchTable', ['']);
    $testable->__call('filterTable', ['job', RunDatabaseBackup::class]);

    expect(FilamentTableRecords::shownKeys($testable, FailedJob::class))->toBe([FilamentTableRecords::recordKey($failedJob)]);
});

it('does not search inside the serialized job', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    queuePageFailedJob(RunDatabaseBackup::class, 'secret-queue-name');

    $testable = Livewire::test(QueueMonitor::class);
    $testable->__call('searchTable', ['secret-queue-name']);

    expect(FilamentTableRecords::shownKeys($testable, FailedJob::class))
        ->toBeEmpty();
});

it('shows the empty state without failed jobs', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(QueueMonitor::class)
        ->assertSeeText(['No failed jobs', 'Jobs that fail appear here.']);
});

it('offers Horizon only to the administrators its gate lets in', function (string $email, bool $visible): void {
    config()->set('horizon.allowed_emails', ['ops@example.com']);
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $user->forceFill(['email' => $email])->save();

    $testable = Livewire::test(QueueMonitor::class);

    $testable->__call($visible ? 'assertActionVisible' : 'assertActionHidden', ['openHorizon']);
})->with([
    'allowed' => ['ops@example.com', true],
    'not allowed' => ['someone@example.com', false],
]);

it('shows the description, then the header with the job flow, the queues and the chart above the failed jobs', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    queuePageFailedJob(RunDatabaseBackup::class, 'backups');

    $this->get(QueueMonitor::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeTextInOrder([
            'How background jobs move along: what is waiting, what is running, what finished and what failed.',
            'Running', 'Pending', 'In progress', 'Completed', 'Failed', 'Queues', 'What is waiting in each queue and how long it has waited against its limit.', 'Jobs per minute', 'Failed jobs', 'RunDatabaseBackup',
        ]);
});

it('links the failed step of the header to the failed jobs table', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    queuePageFailedJob(RunDatabaseBackup::class, 'backups');

    $this->get(QueueMonitor::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeHtmlInOrder(['href="#'.QueueOverview::FAILED_JOBS_ANCHOR.'"', 'id="'.QueueOverview::FAILED_JOBS_ANCHOR.'"', 'RunDatabaseBackup']);
});

it('does not link the failed step when nothing failed, but keeps the anchor on the table', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(QueueMonitor::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertDontSeeHtml('href="#'.QueueOverview::FAILED_JOBS_ANCHOR.'"')
        ->assertSeeHtml('id="'.QueueOverview::FAILED_JOBS_ANCHOR.'"');
});

it('still lists the failed jobs when Redis does not answer', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');
    Exceptions::fake();
    HorizonRepositories::fakeMasterSupervisors(fn (MockInterface $mock) => $mock->allows('all')->andThrow(new RedisException('Connection refused')));
    HorizonRepositories::fakeMetrics(fn (MockInterface $mock) => $mock->allows('measuredQueues')->andThrow(new RedisException('Connection refused')));

    queuePageFailedJob(RunDatabaseBackup::class, 'backups');

    $this->get(QueueMonitor::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeText(['No connection', 'Redis is not answering', 'Horizon is not available', 'There are no snapshots yet.', 'RunDatabaseBackup', 'backups']);
});
