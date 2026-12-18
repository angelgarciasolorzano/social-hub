<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Filament\Widgets\SystemHealthWidget;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $testCase->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00'));
});

/**
 * One stored health check run, finished at the given time, with one result per given status.
 *
 * @param  list<string>  $statuses
 */
function storeSystemHealthRun(array $statuses, CarbonImmutable $finishedAt, string $batch = 'latest-run'): void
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
            'ended_at' => $finishedAt,
            'batch' => $batch,
            'created_at' => $finishedAt,
            'updated_at' => $finishedAt,
        ])->save();
    }
}

/**
 * A task due daily at 03:00, registered a week ago, that ran today at 03:00 unless told otherwise.
 *
 * @param  array<string, mixed>  $attributes
 */
function createSystemHealthTask(string $name, array $attributes = []): void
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

it('counts the checks of the latest run by status, with failed and crashed checks as failures and skipped ones left out', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeSystemHealthRun(['failed', 'failed', 'failed'], CarbonImmutable::now()->subHour(), 'older-run');
    storeSystemHealthRun(['ok', 'ok', 'warning', 'failed', 'crashed', 'skipped'], CarbonImmutable::now()->subMinutes(2));

    $component = Livewire::test(SystemHealthWidget::class)->instance();

    throw_unless($component instanceof SystemHealthWidget, LogicException::class, 'The system health widget must mount.');

    $healthChecks = $component->getHealthChecks();

    expect($healthChecks)->not->toBeNull()
        ->and([$healthChecks['ok'] ?? null, $healthChecks['warning'] ?? null, $healthChecks['failed'] ?? null])->toBe([2, 1, 2])
        ->and($healthChecks['overall'] ?? null)->toBe(SystemHealthWidget::STATUS_FAILED)
        ->and($healthChecks['checkedAt'] ?? null)->toEqual(CarbonImmutable::now()->subMinutes(2));
});

it('shows the overall status and the last check of the latest run', function (array $statuses, string $expectedText): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    /** @var list<string> $statuses */
    storeSystemHealthRun($statuses, CarbonImmutable::now()->subMinutes(2));

    Livewire::test(SystemHealthWidget::class)
        ->assertSeeText('System health')
        ->assertSeeText($expectedText)
        ->assertSeeText('Last checked 2 minutes ago')
        ->assertDontSeeText('No health results yet');
})->with([
    'every check healthy' => [['ok', 'ok'], 'All systems healthy'],
    'a warning' => [['ok', 'warning'], 'Some checks have warnings'],
    'a failure' => [['warning', 'failed'], 'Some checks failed'],
]);

it('shows an empty state before the first health check run', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $testable = Livewire::test(SystemHealthWidget::class);
    $component = $testable->instance();

    throw_unless($component instanceof SystemHealthWidget, LogicException::class, 'The system health widget must mount.');

    expect($component->getHealthChecks())->toBeNull();

    $testable->assertSeeText('No health results yet')
        ->assertDontSeeText('Last checked');
});

it('counts the late and failed scheduled tasks', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    createSystemHealthTask('backup:monitor');
    createSystemHealthTask('activity-log:purge', [
        'last_started_at' => CarbonImmutable::now()->subDays(2),
        'last_finished_at' => CarbonImmutable::now()->subDays(2),
    ]);
    createSystemHealthTask('backup:clean', ['last_failed_at' => CarbonImmutable::now()->setTime(3, 2)]);

    Livewire::test(SystemHealthWidget::class)
        ->assertSeeText('2 tasks need attention')
        ->assertDontSeeText('All tasks on time');
});

it('shows that every scheduled task is on time', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    createSystemHealthTask('backup:monitor');

    Livewire::test(SystemHealthWidget::class)->assertSeeText('All tasks on time');
});

it('links to the health and scheduled tasks pages', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(SystemHealthWidget::class)
        ->assertSeeHtml('href="'.HealthCheckResults::getUrl(panel: 'admin').'"')
        ->assertSeeHtml('href="'.ScheduledTasks::getUrl(panel: 'admin').'"');
});

it('shows the widget in Spanish', function (): void {
    app()->setLocale('es');
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeSystemHealthRun(['ok', 'warning'], CarbonImmutable::now()->subMinutes(2));

    Livewire::test(SystemHealthWidget::class)
        ->assertSeeText('Salud del sistema')
        ->assertSeeText('Algunas comprobaciones tienen advertencias')
        ->assertSeeText('Con advertencia')
        ->assertSeeText('Abrir tareas programadas')
        ->assertDontSeeText('System health');
});

it('hides the widget without admin.monitoring.view', function (): void {
    $authenticatedUser = createUser();
    $authenticatedUser->assignRole(AdminRole::Admin->value);
    grantAdminPermissionThroughTestRole($authenticatedUser, AdminPermission::AdminDashboardView);

    $this->actingAs($authenticatedUser, 'admin');

    expect(SystemHealthWidget::canView())->toBeFalse();

    Livewire::test(SystemHealthWidget::class)->assertForbidden();
});

it('is discovered by the panel and shown with admin.monitoring.view', function (AdminRole $adminRole): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, $adminRole);

    expect(AdminFilamentTestContext::adminPanel()->getWidgets())->toContain(SystemHealthWidget::class)
        ->and(SystemHealthWidget::canView())->toBeTrue();
})->with([AdminRole::AdminMonitoringReader, AdminRole::AdminMonitoringOperator]);
