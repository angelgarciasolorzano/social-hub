<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Queue\QueueMonitor;
use App\Modules\Admin\Jobs\RunBackupCleanup;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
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

    expect($table->getFilter('queue')?->getOptions())->toBe(['backups' => 'backups', 'default' => 'default'])
        ->and($table->getFilter('job')?->getOptions())->toBe([
            RunBackupCleanup::class => 'RunBackupCleanup',
            RunDatabaseBackup::class => 'RunDatabaseBackup',
        ]);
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

    $visible
        ? $testable->assertActionVisible('openHorizon')
        : $testable->assertActionHidden('openHorizon');
})->with([
    'allowed' => ['ops@example.com', true],
    'not allowed' => ['someone@example.com', false],
]);
