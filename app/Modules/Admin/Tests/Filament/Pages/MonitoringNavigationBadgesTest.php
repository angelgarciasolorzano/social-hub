<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Pages\Dashboard;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\Admin\Filament\Pages\Queue\QueueMonitor;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Tests\TestCase;

/**
 * Store a task due daily at 03:00 that failed today.
 */
function storeBadgeFailedTask(string $name): void
{
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => '0 3 * * *',
        'grace_time_in_minutes' => 5,
        'last_started_at' => CarbonImmutable::now()->setTime(3, 0),
        'last_failed_at' => CarbonImmutable::now()->setTime(3, 1),
        'created_at' => CarbonImmutable::now()->subWeek(),
    ])->save();
}

function storeBadgeFailedJob(): void
{
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();
    $failedJobFactory->createOne(['failed_at' => CarbonImmutable::now()->subHour()]);
}

/**
 * The navigation item of a panel page or of the incidents.
 *
 * @param  class-string<Page>|class-string<MonitoringIncidentResource>  $section
 */
function monitoringNavigationItem(string $section): NavigationItem
{
    return $section::getNavigationItems()[0];
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00'));
});

it('shows the number of failing checks in red with its tooltip', function (PreferredLocale $preferredLocale, string $tooltip): void {
    App::setLocale($preferredLocale->value);
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-14 12:00:00');

    $navigationItem = monitoringNavigationItem(HealthCheckResults::class);

    expect($navigationItem->getBadge())->toBe('1')
        ->and($navigationItem->getBadgeColor())->toBe('danger')
        ->and($navigationItem->getBadgeTooltip())->toBe($tooltip);
})->with([
    'English' => [PreferredLocale::ENGLISH, '1 check fails'],
    'Spanish' => [PreferredLocale::SPANISH, '1 comprobación falla'],
]);

it('shows the number of late or failed scheduled tasks in red with its tooltip', function (PreferredLocale $preferredLocale, string $tooltip): void {
    App::setLocale($preferredLocale->value);
    storeBadgeFailedTask('first:task');
    storeBadgeFailedTask('second:task');

    $navigationItem = monitoringNavigationItem(ScheduledTasks::class);

    expect($navigationItem->getBadge())->toBe('2')
        ->and($navigationItem->getBadge())->toBe((string) array_sum(resolve(ScheduledTaskMonitor::class)->problemTaskCounts()))
        ->and($navigationItem->getBadgeColor())->toBe('danger')
        ->and($navigationItem->getBadgeTooltip())->toBe($tooltip);
})->with([
    'English' => [PreferredLocale::ENGLISH, '2 late or failed tasks'],
    'Spanish' => [PreferredLocale::SPANISH, '2 tareas atrasadas o fallidas'],
]);

it('shows the number of jobs that failed in the last 24 hours in red with its tooltip', function (PreferredLocale $preferredLocale, string $tooltip): void {
    App::setLocale($preferredLocale->value);
    storeBadgeFailedJob();
    storeBadgeFailedJob();

    $navigationItem = monitoringNavigationItem(QueueMonitor::class);

    expect($navigationItem->getBadge())->toBe('2')
        ->and($navigationItem->getBadgeColor())->toBe('danger')
        ->and($navigationItem->getBadgeTooltip())->toBe($tooltip);
})->with([
    'English' => [PreferredLocale::ENGLISH, '2 jobs failed in the last 24 hours'],
    'Spanish' => [PreferredLocale::SPANISH, '2 trabajos fallaron en las últimas 24 horas'],
]);

it('shows the number of unresolved incidents with its tooltip', function (PreferredLocale $preferredLocale, string $tooltip): void {
    App::setLocale($preferredLocale->value);
    MonitoringFactories::incident()->createOne();
    MonitoringFactories::incident()->resolved()->createOne();

    $navigationItem = monitoringNavigationItem(MonitoringIncidentResource::class);

    expect($navigationItem->getBadge())->toBe('1')
        ->and($navigationItem->getBadgeTooltip())->toBe($tooltip);
})->with([
    'English' => [PreferredLocale::ENGLISH, '1 unresolved incident'],
    'Spanish' => [PreferredLocale::SPANISH, '1 incidente sin resolver'],
]);

it('colors the incidents by the highest severity among them', function (MonitoringSeverity $monitoringSeverity, string $color): void {
    MonitoringFactories::incident()->createOne(['severity' => MonitoringSeverity::Warning]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Horizon')->createOne(['severity' => $monitoringSeverity]);

    expect(monitoringNavigationItem(MonitoringIncidentResource::class)->getBadgeColor())->toBe($color);
})->with([
    'critical' => [MonitoringSeverity::Critical, 'danger'],
    'warning' => [MonitoringSeverity::Warning, 'warning'],
]);

it('shows no number when nothing needs attention', function (): void {
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-14 12:00:00');

    foreach ([HealthCheckResults::class, ScheduledTasks::class, QueueMonitor::class, MonitoringIncidentResource::class] as $section) {
        $navigationItem = monitoringNavigationItem($section);

        expect($navigationItem->getBadge())->toBeNull()
            ->and($navigationItem->getBadgeTooltip())->toBeNull();
    }
});

it('draws the numbers in the menu of a monitoring reader', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');
    App::setLocale(PreferredLocale::ENGLISH->value);
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-14 12:00:00');
    storeBadgeFailedTask('first:task');
    storeBadgeFailedJob();
    MonitoringFactories::incident()->createOne();

    $this->get(Dashboard::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSee(['1 check fails', '1 late or failed task', '1 job failed in the last 24 hours', '1 unresolved incident']);
});

it('runs no monitoring query for an administrator who cannot see the monitoring', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    DB::enableQueryLog();
    $this->get(Dashboard::getUrl(isAbsolute: false))->assertOk();

    $queries = implode("\n", array_column(DB::getQueryLog(), 'query'));

    expect($queries)->not->toBeEmpty()
        ->not->toContain('health_check_result_history_items')
        ->not->toContain('monitored_scheduled_tasks')
        ->not->toContain('monitoring_incidents')
        ->not->toContain('failed_jobs');
});
