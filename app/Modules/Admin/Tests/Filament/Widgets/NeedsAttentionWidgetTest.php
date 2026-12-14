<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Backups\BackupManagement;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\Admin\Filament\Pages\Queue\QueueMonitor;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Admin\Filament\Widgets\NeedsAttentionWidget;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Services\DashboardBackupSummaryCache;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Tests\Support\AnnouncementTestData;
use App\User\Database\Factories\AccountStatusChangeFactory;
use App\User\Enums\AccountStatus;
use App\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\MetricsRepository;
use Laravel\Horizon\Contracts\WorkloadRepository;
use Livewire\Livewire;
use Mockery\MockInterface;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Tests\TestCase;

function actingAsNeedsAttentionAdministrator(TestCase $testCase, AdminPermission ...$adminPermissions): User
{
    $user = createUser();
    $user->assignRole(AdminRole::Admin->value);

    if ($adminPermissions !== []) {
        $user->givePermissionTo(array_map(
            static fn (AdminPermission $adminPermission): string => $adminPermission->value,
            $adminPermissions,
        ));
    }

    $testCase->actingAs($user, 'admin');

    return $user;
}

/**
 * An announcement in review, last submitted the given number of days ago.
 */
function createAnnouncementWaitingForReview(int $daysAgo): void
{
    $announcement = AnnouncementTestData::factory()->withStatus(AnnouncementStatus::InReview)->createOne();
    AnnouncementTestData::recordSubmission($announcement, CarbonImmutable::now()->subDays($daysAgo));
}

/**
 * A suspended account, suspended the given number of days ago.
 */
function createSuspendedAccount(string $name, int $daysAgo): User
{
    $user = createUser();
    $user->forceFill(['name' => $name, 'status' => AccountStatus::Suspended])->save();

    AccountStatusChangeFactory::new()
        ->suspended()
        ->for($user)
        ->createOne(['created_at' => CarbonImmutable::now()->subDays($daysAgo)]);

    return $user;
}

/**
 * One stored health check run, finished now, with one result per given status.
 *
 * @param  list<string>  $statuses
 */
function storeNeedsAttentionHealthRun(array $statuses): void
{
    foreach ($statuses as $position => $status) {
        $healthCheckResultHistoryItem = new HealthCheckResultHistoryItem;
        $healthCheckResultHistoryItem->forceFill([
            'check_name' => 'Check'.$position,
            'check_label' => 'Check '.$position,
            'status' => $status,
            'notification_message' => '',
            'short_summary' => '',
            'meta' => [],
            'ended_at' => now(),
            'batch' => 'needs-attention-run',
        ])->save();
    }
}

/**
 * A task due daily at 03:00, registered a week ago, that ran today at 03:00 unless told otherwise.
 *
 * @param  array<string, mixed>  $attributes
 */
function createNeedsAttentionTask(string $name, array $attributes = []): void
{
    $ranAt = CarbonImmutable::now()->setTime(3, 0);

    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => '0 3 * * *',
        'grace_time_in_minutes' => 5,
        'last_started_at' => $ranAt,
        'last_finished_at' => $ranAt->addMinute(),
        'created_at' => CarbonImmutable::now()->subWeek(),
        ...$attributes,
    ])->save();
}

/**
 * Horizon with the given supervisor status (null for none running) and the given queues, waiting the given seconds.
 *
 * @param  array<string, int>  $waitsByQueue
 */
function needsAttentionHorizon(?string $status = 'running', array $waitsByQueue = ['default' => 0]): void
{
    test()->mock(MasterSupervisorRepository::class, fn (MockInterface $mock) => $mock->allows('all')->andReturn($status === null ? [] : [(object) ['status' => $status]]));
    test()->mock(WorkloadRepository::class, fn (MockInterface $mock) => $mock->allows('get')->andReturn(array_map(
        static fn (string $queue, int $wait): array => ['name' => $queue, 'length' => 0, 'wait' => $wait, 'processes' => 1],
        array_keys($waitsByQueue),
        $waitsByQueue,
    )));
    test()->mock(MetricsRepository::class, fn (MockInterface $mock) => $mock->allows('jobsProcessedPerMinute')->andReturn(0.0));
}

/**
 * Store the given number of failed jobs, each failed the given hours ago.
 */
function storeNeedsAttentionFailedJobs(int $count, int $hoursAgo = 1): void
{
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory()->count($count);
    $failedJobFactory->create(['failed_at' => CarbonImmutable::now()->subHours($hoursAgo)]);
}

function storeFreshDashboardBackup(): void
{
    storeBackupArchive((new RunDatabaseBackup)->filename, 'dashboard backup', now()->subMinutes(30));
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));
    config()->set('backup.backup.name', 'social-hub-test');
    config()->set('backup.monitor_backups.0.name', 'social-hub-test');
    Cache::forget(DashboardBackupSummaryCache::KEY);
    Storage::fake('backups');

    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    needsAttentionHorizon();
    config()->set('horizon.waits', ['redis:default' => 60, 'redis:backups' => 300]);
});

it('shows the announcements to review, the recent suspensions and the backup problems', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator(
        $testCase,
        AdminPermission::AdminAnnouncementsReview,
        AdminPermission::AdminAnnouncementsViewAny,
        AdminPermission::AdminUsersViewAny,
        AdminPermission::AdminUsersView,
        AdminPermission::AdminBackupsView,
    );
    createAnnouncementWaitingForReview(1);
    createAnnouncementWaitingForReview(3);
    $suspendedUser = createSuspendedAccount('Recently Suspended', 2);

    Livewire::test(NeedsAttentionWidget::class)
        ->assertSeeText('Announcements to review')
        ->assertSeeText('2 announcements are waiting for review')
        ->assertSeeText('1 has waited more than 2 days')
        ->assertSee(AnnouncementResource::getUrl('index', panel: 'admin'))
        ->assertSeeText('Recently suspended accounts')
        ->assertSeeText('Recently Suspended')
        ->assertSeeText('Suspended 2 days ago')
        ->assertSee(UserResource::getUrl('view', ['record' => $suspendedUser], panel: 'admin'))
        ->assertSeeText('There are no backups yet')
        ->assertSee(BackupManagement::getUrl(panel: 'admin'))
        ->assertDontSeeText('Nothing pending');
});

it('leaves out old suspensions and accounts that were reactivated', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminUsersViewAny);
    createSuspendedAccount('Suspended Long Ago', 8);
    $reactivatedUser = createSuspendedAccount('Reactivated Since', 1);
    $reactivatedUser->forceFill(['status' => AccountStatus::Active])->save();

    Livewire::test(NeedsAttentionWidget::class)
        ->assertDontSeeText('Suspended Long Ago')
        ->assertDontSeeText('Reactivated Since')
        ->assertSeeText('Nothing pending');
});

it('loads the suspended accounts without a query per row', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminUsersViewAny);

    $queryCount = static function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(NeedsAttentionWidget::class);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    createSuspendedAccount('First Suspended', 1);
    $queryCount();
    $oneRowQueryCount = $queryCount();

    foreach (range(2, 5) as $position) {
        createSuspendedAccount("Suspended {$position}", 1);
    }

    expect($queryCount())->toBe($oneRowQueryCount);
});

it('hides the announcements to an administrator who may not review them', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminAnnouncementsViewAny, AdminPermission::AdminUsersViewAny);
    createAnnouncementWaitingForReview(3);

    Livewire::test(NeedsAttentionWidget::class)
        ->assertDontSeeText('Announcements to review')
        ->assertSeeText('Nothing pending');
});

it('says nothing is pending when every allowed section is clear', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator(
        $testCase,
        AdminPermission::AdminAnnouncementsReview,
        AdminPermission::AdminUsersViewAny,
        AdminPermission::AdminBackupsView,
    );
    storeFreshDashboardBackup();

    Livewire::test(NeedsAttentionWidget::class)
        ->assertSeeText('Nothing pending')
        ->assertSeeText('Everything is in order.')
        ->assertDontSeeText('Backups');
});

it('says the backup status is unavailable and keeps the other sections when the backup storage fails', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminUsersViewAny, AdminPermission::AdminBackupsView);
    createSuspendedAccount('Recently Suspended', 1);
    config()->set('backup.backup.destination.disks', []);
    Exceptions::fake();

    Livewire::test(NeedsAttentionWidget::class)
        ->assertSeeText('The backup status could not be loaded')
        ->assertSeeText('Recently Suspended');

    Exceptions::assertReported(RuntimeException::class);
});

it('forbids the widget to an administrator who may see no section', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminDashboardView);

    Livewire::test(NeedsAttentionWidget::class)->assertForbidden();
});

it('shows the failing health checks and the late and failed scheduled tasks with links to their pages', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminMonitoringView);
    storeNeedsAttentionHealthRun(['ok', 'failed', 'crashed', 'warning']);
    createNeedsAttentionTask('backup:monitor');
    createNeedsAttentionTask('activity-log:purge', [
        'last_started_at' => CarbonImmutable::now()->subDays(2),
        'last_finished_at' => CarbonImmutable::now()->subDays(2),
    ]);
    createNeedsAttentionTask('backup:clean', ['last_failed_at' => CarbonImmutable::now()->setTime(3, 2)]);

    Livewire::test(NeedsAttentionWidget::class)
        ->assertSeeText('Health checks')
        ->assertSeeText('2 checks failed')
        ->assertSeeText('1 check has a warning')
        ->assertSee(HealthCheckResults::getUrl(panel: 'admin'))
        ->assertSeeText('Scheduled tasks')
        ->assertSeeText('1 task is late')
        ->assertSeeText('1 task failed on its last run')
        ->assertSee(ScheduledTasks::getUrl(panel: 'admin'))
        ->assertDontSeeText('Nothing pending');
});

it('hides the monitoring sections while every check is healthy and every task is on time', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminMonitoringView);
    storeNeedsAttentionHealthRun(['ok', 'skipped']);
    createNeedsAttentionTask('backup:monitor');

    Livewire::test(NeedsAttentionWidget::class)
        ->assertSeeText('Nothing pending')
        ->assertDontSeeText('Health checks')
        ->assertDontSeeText('Scheduled tasks');
});

it('shows the monitoring sections in Spanish', function (): void {
    app()->setLocale('es');
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminMonitoringView);
    storeNeedsAttentionHealthRun(['warning', 'warning']);
    createNeedsAttentionTask('backup:clean', ['last_failed_at' => CarbonImmutable::now()->setTime(3, 2)]);

    Livewire::test(NeedsAttentionWidget::class)
        ->assertSeeText('Chequeos de salud')
        ->assertSeeText('2 chequeos tienen advertencias')
        ->assertSeeText('1 tarea falló en su última ejecución')
        ->assertSeeText('Abrir tareas programadas');
});

it('hides the monitoring sections and runs none of their queries without admin.monitoring.view', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminUsersViewAny);
    storeNeedsAttentionHealthRun(['failed']);
    createNeedsAttentionTask('backup:clean', ['last_failed_at' => CarbonImmutable::now()->setTime(3, 2)]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $testable = Livewire::test(NeedsAttentionWidget::class);
    DB::disableQueryLog();

    $monitoringQueries = array_filter(
        array_column(DB::getQueryLog(), 'query'),
        static fn (string $query): bool => str_contains($query, 'health_check_result_history_items')
            || str_contains($query, 'monitored_scheduled_task')
            || str_contains($query, 'failed_jobs'),
    );

    $testable->assertDontSeeText('Health checks')
        ->assertDontSeeText('Scheduled tasks')
        ->assertSeeText('Nothing pending');

    expect($monitoringQueries)->toBeEmpty();
});

it('shows the failed jobs of the last day, the queue waiting over its limit and a paused Horizon with a link to the queue', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminMonitoringView);
    needsAttentionHorizon('paused', ['default' => 90, 'backups' => 400]);
    storeNeedsAttentionFailedJobs(2);
    storeNeedsAttentionFailedJobs(1, hoursAgo: 30);

    Livewire::test(NeedsAttentionWidget::class)
        ->assertSeeText('Queue')
        ->assertSeeText('2 jobs failed in the last 24 hours')
        ->assertSeeText('Horizon is paused')
        ->assertSeeText('The backups queue waits 400 s, over its limit of 300 s')
        ->assertDontSeeText('The default queue waits')
        ->assertSee(QueueMonitor::getUrl(panel: 'admin'))
        ->assertDontSeeText('Nothing pending');
});

it('says Horizon is not running when no supervisor is', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminMonitoringView);
    needsAttentionHorizon(null);

    Livewire::test(NeedsAttentionWidget::class)
        ->assertSeeText('Horizon is not running')
        ->assertDontSeeText('jobs failed');
});

it('says the queue status could not be loaded and keeps the failed jobs when Redis does not answer', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminMonitoringView);
    Exceptions::fake();
    test()->mock(MasterSupervisorRepository::class, fn (MockInterface $mock) => $mock->allows('all')->andThrow(new RedisException('Connection refused')));
    storeNeedsAttentionFailedJobs(1);

    Livewire::test(NeedsAttentionWidget::class)
        ->assertSeeText('The queue status could not be loaded')
        ->assertSeeText('1 job failed in the last 24 hours');

    Exceptions::assertReportedCount(1);
});

it('hides the queue section while Horizon runs, no job failed in the last day and every queue is within its limit', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminMonitoringView);
    needsAttentionHorizon('running', ['default' => 60]);
    storeNeedsAttentionFailedJobs(1, hoursAgo: 30);

    Livewire::test(NeedsAttentionWidget::class)
        ->assertSeeText('Nothing pending')
        ->assertDontSeeText('Open queue');
});

it('shows the queue section in Spanish', function (): void {
    app()->setLocale('es');
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsNeedsAttentionAdministrator($testCase, AdminPermission::AdminMonitoringView);
    needsAttentionHorizon(null);
    storeNeedsAttentionFailedJobs(3);

    Livewire::test(NeedsAttentionWidget::class)
        ->assertSeeText('3 trabajos fallaron en las últimas 24 horas')
        ->assertSeeText('Horizon no está corriendo')
        ->assertSeeText('Abrir cola');
});
