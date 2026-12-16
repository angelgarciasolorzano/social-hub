<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringReportFormat;
use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Exceptions\MonitoringReportRejectedException;
use App\Modules\Admin\Jobs\GenerateMonitoringReport;
use App\Modules\Admin\Models\MonitoredScheduledTask;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Services\MonitoringReportManager;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\StreamedResponse;

beforeEach(function (): void {
    $this->seed(AdminAuthorizationSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-12-17 12:00:00'));
    app()->setLocale('en');
    Queue::fake();
    Storage::fake('local');
});

function reportAdministrator(AdminRole $adminRole = AdminRole::AdminMonitoringReader): User
{
    $user = createUserPreferring(PreferredLocale::SPANISH);
    $user->assignRole($adminRole->value);

    return $user;
}

function monitoringReportManager(): MonitoringReportManager
{
    return resolve(MonitoringReportManager::class);
}

it('creates a pending report in the language of who asks, sends it to the queue and audits it', function (MonitoringReportType $monitoringReportType, ?string $targetKey): void {
    MonitoredScheduledTask::query()->create(['name' => 'database-backup', 'type' => 'job', 'cron_expression' => '0 1 * * *', 'grace_time_in_minutes' => 5]);
    $user = reportAdministrator();

    $monitoringReport = monitoringReportManager()->request($user, $monitoringReportType, 30, $targetKey);

    expect($monitoringReport->refresh())
        ->type->toBe($monitoringReportType)
        ->target_key->toBe($targetKey)
        ->format->toBe(MonitoringReportFormat::Pdf)
        ->period_days->toBe(30)
        ->locale->toBe(PreferredLocale::SPANISH)
        ->status->toBe(MonitoringReportStatus::Pending)
        ->requested_by_user_id->toBe($user->id);

    Queue::assertPushed(static fn (GenerateMonitoringReport $generateMonitoringReport): bool => $generateMonitoringReport->monitoringReport->is($monitoringReport)
        && $generateMonitoringReport->afterCommit === true);

    $activity = Activity::query()->sole();

    expect($activity->event)->toBe(ActivityLogAdminEvent::MonitoringReportRequested->value)
        ->and($activity->causer_id)->toBe($user->id)
        ->and($activity->properties?->all())->toEqual([
            'report_id' => $monitoringReport->id, 'type' => $monitoringReportType->value, 'target' => $targetKey, 'period_days' => 30,
        ]);
})->with([
    [MonitoringReportType::System, null],
    [MonitoringReportType::Incidents, null],
    [MonitoringReportType::ScheduledTask, 'database-backup'],
    [MonitoringReportType::HealthCheck, 'Redis'],
]);

it('rejects what a report cannot be, without creating it', function (MonitoringReportType $monitoringReportType, int $periodDays, ?string $targetKey, string $message): void {
    $user = reportAdministrator();

    expect(fn (): MonitoringReport => monitoringReportManager()->request($user, $monitoringReportType, $periodDays, $targetKey))
        ->toThrow(MonitoringReportRejectedException::class, $message)
        ->and(MonitoringReport::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);

    Queue::assertNothingPushed();
})->with([
    'a check that does not exist' => [MonitoringReportType::HealthCheck, 7, 'gone', 'That check or scheduled task does not exist.'],
    'a task that does not exist' => [MonitoringReportType::ScheduledTask, 7, 'gone', 'That check or scheduled task does not exist.'],
    'a check report without its check' => [MonitoringReportType::HealthCheck, 7, null, 'That check or scheduled task does not exist.'],
    'a system report with a check' => [MonitoringReportType::System, 7, 'Redis', 'That check or scheduled task does not exist.'],
    '90 days of a task' => [MonitoringReportType::ScheduledTask, 90, 'database-backup', 'That period is not available for this report.'],
    'a period nobody offers' => [MonitoringReportType::System, 8, null, 'That period is not available for this report.'],
]);

it('rejects another report while the same administrator has three waiting', function (): void {
    $user = reportAdministrator();
    MonitoringFactories::report()->count(MonitoringReportManager::MAX_PENDING)->create();
    MonitoringFactories::report()->ready()->createOne(['requested_by_user_id' => $user]);
    MonitoringFactories::report()->count(MonitoringReportManager::MAX_PENDING - 1)->create(['requested_by_user_id' => $user]);

    $monitoringReport = monitoringReportManager()->request($user, MonitoringReportType::System, 7);

    expect(fn (): MonitoringReport => monitoringReportManager()->request($user, MonitoringReportType::System, 7))
        ->toThrow(MonitoringReportRejectedException::class, 'You already have 3 reports being generated.');

    $monitoringReport->update(['status' => MonitoringReportStatus::Failed]);

    expect(monitoringReportManager()->request($user, MonitoringReportType::System, 7)->exists)->toBeTrue();
});

it('downloads the file with a readable name and audits it', function (): void {
    Storage::disk('local')->put('monitoring-reports/file.pdf', '%PDF-content');
    $user = reportAdministrator();
    $monitoringReport = MonitoringFactories::report()->ready('monitoring-reports/file.pdf')
        ->createOne(['type' => MonitoringReportType::HealthCheck, 'target_key' => 'Redis']);

    $testResponse = TestResponse::fromBaseResponse(monitoringReportManager()->download($user, $monitoringReport));

    $testResponse->assertDownload('health-check-redis-2026-12-17.pdf')->assertHeader('Content-Type', 'application/pdf');
    expect($testResponse->streamedContent())->toBe('%PDF-content')
        ->and(Activity::query()->sole()->event)->toBe(ActivityLogAdminEvent::MonitoringReportDownloaded->value);
});

it('says that the file is missing instead of failing', function (MonitoringReport $monitoringReport): void {
    $user = reportAdministrator();

    expect(fn (): StreamedResponse => monitoringReportManager()->download($user, $monitoringReport))
        ->toThrow(MonitoringReportRejectedException::class, 'The file is no longer there.')
        ->and(Activity::query()->count())->toBe(0);
})->with([
    'a file that is not in the disk' => fn (): MonitoringReport => MonitoringFactories::report()->ready('monitoring-reports/gone.pdf')->createOne(),
    'a report that is not ready' => fn (): MonitoringReport => MonitoringFactories::report()->createOne(),
]);

it('deletes the report with its file once and audits it', function (): void {
    Storage::disk('local')->put('monitoring-reports/file.pdf', '%PDF-content');
    $user = reportAdministrator();
    $monitoringReport = MonitoringFactories::report()->ready('monitoring-reports/file.pdf')->createOne(['requested_by_user_id' => $user]);

    expect(monitoringReportManager()->delete($user, $monitoringReport))->toBeTrue()
        ->and(monitoringReportManager()->delete($user, $monitoringReport))->toBeFalse()
        ->and(MonitoringReport::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBeEmpty()
        ->and(Activity::query()->sole()->event)->toBe(ActivityLogAdminEvent::MonitoringReportDeleted->value);
});

it('refuses what the policy does not allow', function (): void {
    $user = createUser();
    $reader = reportAdministrator();
    $monitoringReport = MonitoringFactories::report()->ready()->createOne();

    expect(fn (): MonitoringReport => monitoringReportManager()->request($user, MonitoringReportType::System, 7))->toThrow(AuthorizationException::class)
        ->and(fn (): StreamedResponse => monitoringReportManager()->download($user, $monitoringReport))->toThrow(AuthorizationException::class)
        ->and(fn (): bool => monitoringReportManager()->delete($reader, $monitoringReport))->toThrow(AuthorizationException::class)
        ->and(MonitoringReport::query()->count())->toBe(1)
        ->and(Activity::query()->count())->toBe(0);
});
