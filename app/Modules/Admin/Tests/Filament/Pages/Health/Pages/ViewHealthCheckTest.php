<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Spatie\Health\Commands\RunHealthChecksCommand;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Tests\TestCase;

function viewHealthCheckPageUrl(string $checkName): string
{
    return ViewHealthCheck::getUrl(['check' => $checkName], isAbsolute: false);
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00', 'UTC'));
    config([
        'module.admin_monitoring.health.disk_warning_percentage' => 70,
        'module.admin_monitoring.health.disk_failure_percentage' => 90,
    ]);
});

it('shows the status, since when, the last run and the measurement against its limits from the stored history', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 60], '2026-12-14 08:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'warning', ['disk_space_used_percentage' => 71], '2026-12-14 09:00:00', 'The disk is almost full (71% used).');
    storeHealthHistoryRun('UsedDiskSpace', 'warning', ['disk_space_used_percentage' => 72], '2026-12-14 11:00:00', 'The disk is almost full (72% used).');
    $storedRuns = HealthCheckResultHistoryItem::query()->count();

    $this->get(viewHealthCheckPageUrl('UsedDiskSpace'))
        ->assertOk()
        ->assertSeeText([
            'Disk space',
            'Measures how full the server disk is',
            'Since 3 hours ago',
            'Dec 14, 2026 11:00',
            'The disk is almost full (72% used).',
            'Disk used',
            '72 %',
            'Warning at 70 %',
            'Fails at 90 %',
        ]);

    expect(HealthCheckResultHistoryItem::query()->count())->toBe($storedRuns);
});

it('describes a check without results with the empty state and no measurements', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(viewHealthCheckPageUrl('Database'))
        ->assertOk()
        ->assertSeeText(['Database', 'Checks that the application can connect to its database.', 'This check has no stored results yet.'])
        ->assertDontSeeText('Measurements');
});

it('forbids the page without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(viewHealthCheckPageUrl('Database'))->assertForbidden();
});

it('responds with not found for a check that is not registered', function (string $checkName): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    storeHealthHistoryRun($checkName, 'ok', [], '2026-12-14 11:00:00');

    $this->get('/admin/health/'.$checkName)->assertNotFound();
})->with(['unknown name' => ['Mailgun'], 'other case' => ['database']]);

it('lives at the check path and stays out of the navigation', function (): void {
    expect(viewHealthCheckPageUrl('UsedDiskSpace'))->toBe('/admin/health/UsedDiskSpace')
        ->and(ViewHealthCheck::shouldRegisterNavigation())->toBeFalse();
});

it('offers run the checks to a monitoring operator only', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    Artisan::shouldReceive('call')->once()->with(RunHealthChecksCommand::class)->andReturn(0);

    Livewire::test(ViewHealthCheck::class, ['check' => 'Database'])
        ->__call('callAction', [TestAction::make('runChecks')])
        ->__call('assertNotified', ['The health checks ran.']);

    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(ViewHealthCheck::class, ['check' => 'Database'])
        ->__call('assertActionHidden', [TestAction::make('runChecks')]);
});

it('links the backups check to Backups only with the backups view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminBackupsReader);

    Livewire::test(ViewHealthCheck::class, ['check' => 'Backups'])
        ->assertSeeText(['Related', 'Open backups']);

    Livewire::test(ViewHealthCheck::class, ['check' => 'Database'])
        ->assertDontSeeText('Open backups');

    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(ViewHealthCheck::class, ['check' => 'Backups'])
        ->assertDontSeeText('Open backups');
});

it('links the scheduler checks to the scheduled tasks', function (string $checkName): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(ViewHealthCheck::class, ['check' => $checkName])
        ->assertSeeText('Open scheduled tasks');
})->with(['Schedule', 'ScheduledTasks']);

it('keeps the check locked against a change from the browser', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    expect(fn (): mixed => Livewire::test(ViewHealthCheck::class, ['check' => 'Database'])->set('checkName', 'Backups'))
        ->toThrow('Cannot update locked property: [checkName]');
});

it('mounts the cards, the growth chart and the timeline of its own check, in that order', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 60], '2026-12-14 11:00:00');
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-14 11:00:00', 'Redis is down');

    $this->get(viewHealthCheckPageUrl('UsedDiskSpace'))
        ->assertOk()
        ->assertSeeTextInOrder(['Uptime (24 h)', 'Projection', 'Growth', 'Status changes'])
        ->assertDontSeeText('Redis is down');
});

it('leaves the growth chart out on a check that measures nothing', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 11:00:00');

    $this->get(viewHealthCheckPageUrl('Database'))
        ->assertOk()
        ->assertSeeTextInOrder(['Uptime (24 h)', 'Uptime (7 days)', 'Status changes'])
        ->assertDontSeeText('Growth');
});
