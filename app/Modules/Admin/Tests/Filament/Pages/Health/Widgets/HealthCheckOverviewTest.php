<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Health\Widgets\HealthCheckOverview;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00', 'UTC'));
    config([
        'module.admin_monitoring.health.disk_warning_percentage' => 70,
        'module.admin_monitoring.health.disk_failure_percentage' => 90,
    ]);
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
});

it('shows the share of OK runs of the last 24 hours', function (): void {
    foreach (range(0, 23) as $hoursAgo) {
        storeHealthHistoryRun('Database', $hoursAgo < 6 ? 'failed' : 'ok', [], CarbonImmutable::now()->subMinutes(30)->subHours($hoursAgo)->toDateTimeString());
    }

    Livewire::test(HealthCheckOverview::class, ['checkName' => 'Database'])
        ->assertSeeText(['Uptime (24 h)', '75%', 'Some runs had problems', 'Uptime (7 days)'])
        ->assertDontSeeText(['Current value', 'Projection']);
});

it('shows a dash on both uptime cards for a check without runs', function (): void {
    Livewire::test(HealthCheckOverview::class, ['checkName' => 'UsedDiskSpace'])
        ->assertSeeText(['Uptime (24 h)', '—', 'No runs'])
        ->assertDontSeeText(['Current value', 'Projection']);
});

it('shows the measurement against its limit and in how many days it reaches it', function (): void {
    foreach ([74, 75, 76, 77, 78] as $daysAgo => $usedPercentage) {
        storeHealthHistoryRun('UsedDiskSpace', 'warning', ['disk_space_used_percentage' => $usedPercentage], CarbonImmutable::today()->subDays(4 - $daysAgo)->addHours(9)->toDateTimeString());
    }

    Livewire::test(HealthCheckOverview::class, ['checkName' => 'UsedDiskSpace'])
        ->assertSeeText(['Current value', 'Disk used', '78 %', 'Fails at 90 %', 'Projection', '12 days', 'Until the failure limit', 'At the pace of the last 30 days', '0%', 'Some runs had problems']);
});

it('shows no growth trend for a measurement that does not grow', function (): void {
    foreach ([60, 58, 55] as $daysAgo => $usedPercentage) {
        storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => $usedPercentage], CarbonImmutable::today()->subDays(2 - $daysAgo)->addHours(9)->toDateTimeString());
    }

    Livewire::test(HealthCheckOverview::class, ['checkName' => 'UsedDiskSpace'])
        ->assertSeeText(['55 %', 'No growth trend', '100%', 'All runs OK']);
});

it('reads only its own check and keeps it locked against a change from the browser', function (): void {
    storeHealthHistoryRun('UsedDiskSpace', 'failed', ['disk_space_used_percentage' => 95], CarbonImmutable::now()->subHour()->toDateTimeString());
    storeHealthHistoryRun('Database', 'ok', [], CarbonImmutable::now()->subHour()->toDateTimeString());

    $testable = Livewire::test(HealthCheckOverview::class, ['checkName' => 'Database'])
        ->assertSeeText('100%')
        ->assertDontSeeText('95 %');

    expect(fn (): mixed => $testable->set('checkName', 'UsedDiskSpace'))
        ->toThrow('Cannot update locked property: [checkName]');
});

it('is hidden without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin);

    expect(HealthCheckOverview::canView())->toBeFalse();
});
