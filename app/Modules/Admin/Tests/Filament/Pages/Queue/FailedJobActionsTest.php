<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Queue\QueueMonitor;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FakeQueue;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Store the given number of failures of the database backup.
 *
 * @return list<FailedJob>
 */
function failedBackups(int $count): array
{
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();

    $failedJobs = [];

    for ($created = 0; $created < $count; $created++) {
        $failedJobs[] = $failedJobFactory->forJob(RunDatabaseBackup::class, 'backups')->createOne();
    }

    return $failedJobs;
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    Queue::fake();
});

it('retries a failed job from its row', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    [$failedJob] = failedBackups(1);

    $testable = Livewire::test(QueueMonitor::class);
    $testable->__call('callAction', [TestAction::make('retryFailedJob')->table($failedJob)]);

    Notification::assertNotified('1 job was retried.');

    expect(FilamentTableRecords::shownKeys($testable, FailedJob::class))
        ->toBeEmpty()
        ->and(FakeQueue::rawPushedQueues())->toHaveCount(1)
        ->and(Activity::query()->where('event', ActivityLogAdminEvent::FailedJobRetried->value)->count())->toBe(1);
});

it('discards the selected failed jobs at once', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $failedJobs = failedBackups(3);

    $testable = Livewire::test(QueueMonitor::class);
    $testable->__call('selectTableRecords', [array_map(FilamentTableRecords::recordKey(...), $failedJobs)]);
    $testable->__call('callAction', [TestAction::make('forgetFailedJobs')->table()->bulk()]);

    Notification::assertNotified('3 jobs were discarded.');

    expect(FailedJob::query()->count())->toBe(0)
        ->and(FakeQueue::rawPushedQueues())->toBeEmpty()
        ->and(Activity::query()->where('event', ActivityLogAdminEvent::FailedJobForgotten->value)->count())->toBe(3);
});

it('retries the selected failed jobs at once', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $failedJobs = failedBackups(2);

    $testable = Livewire::test(QueueMonitor::class);
    $testable->__call('selectTableRecords', [array_map(FilamentTableRecords::recordKey(...), $failedJobs)]);
    $testable->__call('callAction', [TestAction::make('retryFailedJobs')->table()->bulk()]);

    Notification::assertNotified('2 jobs were retried.');

    expect(FailedJob::query()->count())->toBe(0)
        ->and(FakeQueue::rawPushedQueues())->toHaveCount(2);
});

it('says no job was handled when the selected failures no longer exist', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $failedJobs = failedBackups(2);

    $testable = Livewire::test(QueueMonitor::class);
    $testable->__call('selectTableRecords', [array_map(FilamentTableRecords::recordKey(...), $failedJobs)]);
    FailedJob::query()->delete();
    $testable->__call('callAction', [TestAction::make('forgetFailedJobs')->table()->bulk()]);

    Notification::assertNotified('No job was discarded: they no longer exist.');

    expect(Activity::query()->count())->toBe(0);
});

it('hides the row and bulk actions from a monitoring reader', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    [$failedJob] = failedBackups(1);

    $testable = Livewire::test(QueueMonitor::class);

    foreach ([
        TestAction::make('retryFailedJob')->table($failedJob),
        TestAction::make('forgetFailedJob')->table($failedJob),
        TestAction::make('retryFailedJobs')->table()->bulk(),
        TestAction::make('forgetFailedJobs')->table()->bulk(),
    ] as $testAction) {
        $testable->__call('assertActionHidden', [$testAction]);
    }

    expect(FailedJob::query()->count())->toBe(1);
});
