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
        ->assertDontSeeText(['No health results yet', 'Healthy', 'Warning', 'need attention', 'All tasks on time']);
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

it('shows the uptime of 24 hours and 7 days and one bar per hour', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeSystemHealthRun(['failed', 'failed'], CarbonImmutable::now()->subDays(3), 'days-ago');
    storeSystemHealthRun([...array_fill(0, 9, 'ok'), 'warning'], CarbonImmutable::now()->subHours(3), 'three-hours-ago');
    storeSystemHealthRun(['ok', 'failed'], CarbonImmutable::now()->subHours(2), 'two-hours-ago');
    storeSystemHealthRun(['ok', 'ok'], CarbonImmutable::now()->subMinutes(2));

    $testable = Livewire::test(SystemHealthWidget::class);
    $component = $testable->instance();

    throw_unless($component instanceof SystemHealthWidget, LogicException::class, 'The system health widget must mount.');

    $uptime = $component->getUptime();
    $bars = $uptime['bars'];

    expect($uptime['last24Hours'])->toBe('85.7 %')
        ->and($uptime['last7Days'])->toBe('75 % in 7 days')
        ->and($bars)->toHaveCount(24)
        ->and($bars[20])->toBe(['height' => 90, 'tone' => 'warning', 'label' => '09:00 · 90 %'])
        ->and($bars[21])->toBe(['height' => 50, 'tone' => 'danger', 'label' => '10:00 · 50 %'])
        ->and($bars[22])->toBe(['height' => 100, 'tone' => 'success', 'label' => '11:00 · 100 %'])
        ->and($bars[23])->toBe(['height' => 12, 'tone' => 'gray', 'label' => '12:00 · no runs'])
        ->and($bars[0]['label'])->toBe('13:00 · no runs');

    $testable->assertSeeText(['Uptime, 24 hours', '85.7 %', '75 % in 7 days', 'By hour'])
        ->assertSeeHtml('title="10:00 · 50 %"');
});

it('says that there are no runs in the last 24 hours when the latest run is older', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeSystemHealthRun(['ok'], CarbonImmutable::now()->subDays(2));

    Livewire::test(SystemHealthWidget::class)
        ->assertSeeTextInOrder(['Uptime, 24 hours', 'No runs', '100 % in 7 days']);
});

it('links to the health and scheduled tasks pages, and only to health before the first run', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(SystemHealthWidget::class)
        ->assertSeeHtml('href="'.HealthCheckResults::getUrl(panel: 'admin').'"')
        ->assertDontSeeHtml('href="'.ScheduledTasks::getUrl(panel: 'admin').'"');

    storeSystemHealthRun(['ok'], CarbonImmutable::now()->subMinutes(2));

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
        ->assertSeeText('Disponibilidad, 24 horas')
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
