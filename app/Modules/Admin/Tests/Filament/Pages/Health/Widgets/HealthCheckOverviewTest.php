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
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
});

function healthCheckOverviewOf(string $checkName): HealthCheckOverview
{
    $component = Livewire::test(HealthCheckOverview::class, ['checkName' => $checkName])->instance();
    assert($component instanceof HealthCheckOverview);

    return $component;
}

it('shows the share of OK runs of the last 24 hours and 7 days', function (): void {
    foreach (range(0, 23) as $hoursAgo) {
        storeHealthHistoryRun('Database', $hoursAgo < 6 ? 'failed' : 'ok', [], CarbonImmutable::now()->subMinutes(30)->subHours($hoursAgo)->toDateTimeString());
    }

    Livewire::test(HealthCheckOverview::class, ['checkName' => 'Database'])
        ->assertSeeTextInOrder(['Uptime', 'One mark per day, last 30 days', 'Uptime (24 h)', '75%', 'Some runs had problems', 'Uptime (7 days)'])
        ->assertDontSeeText(['Current value', 'Projection']);
});

it('marks the 30 days from the oldest to today, a day with failures by its icon and text', function (): void {
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-13 09:00:00');
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-13 10:00:00');
    storeHealthHistoryRun('Database', 'warning', [], '2026-12-14 09:00:00');
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 10:00:00');

    $dayMarks = healthCheckOverviewOf('Database')->dayMarks();

    expect($dayMarks)->toHaveCount(30)
        ->and($dayMarks[0]['date'])->toBe('Nov 15, 2026')
        ->and($dayMarks[29]['date'])->toBe('Dec 14, 2026')
        ->and($dayMarks[28]['result']['label'])->toBe('Failed')
        ->and($dayMarks[28]['details'])->toBe(['50 % healthy', '1 failed run'])
        ->and($dayMarks[29]['result']['label'])->toBe('Warning')
        ->and($dayMarks[29]['details'])->toBe(['50 % healthy', '1 run with a warning']);

    Livewire::test(HealthCheckOverview::class, ['checkName' => 'Database'])
        ->assertSeeText(['Dec 13, 2026: Failed', '1 failed run', 'Nov 15, 2026']);
});

it('shows a new check as without data on the previous days, never as failed', function (): void {
    storeHealthHistoryRun('UsedDiskSpace', 'ok', [], CarbonImmutable::now()->subHour()->toDateTimeString());

    $dayMarks = healthCheckOverviewOf('UsedDiskSpace')->dayMarks();

    expect(array_unique(array_column(array_column(array_slice($dayMarks, 0, 29), 'result'), 'label')))->toBe(['No data'])
        ->and($dayMarks[29]['result']['label'])->toBe('Healthy');

    Livewire::test(HealthCheckOverview::class, ['checkName' => 'UsedDiskSpace'])
        ->assertSeeText(['100%', 'All runs OK'])
        ->assertDontSeeText('Failed');
});

it('shows a dash on both uptime figures for a check without runs', function (): void {
    Livewire::test(HealthCheckOverview::class, ['checkName' => 'UsedDiskSpace'])
        ->assertSeeText(['Uptime (24 h)', '—', 'No runs']);
});

it('reads only its own check and keeps it locked against a change from the browser', function (): void {
    storeHealthHistoryRun('UsedDiskSpace', 'failed', [], CarbonImmutable::now()->subHour()->toDateTimeString());
    storeHealthHistoryRun('Database', 'ok', [], CarbonImmutable::now()->subHour()->toDateTimeString());

    $testable = Livewire::test(HealthCheckOverview::class, ['checkName' => 'Database'])
        ->assertSeeText('100%')
        ->assertDontSeeText('Failed');

    expect(fn (): mixed => $testable->set('checkName', 'UsedDiskSpace'))
        ->toThrow('Cannot update locked property: [checkName]');
});

it('is hidden without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin);

    expect(HealthCheckOverview::canView())->toBeFalse();
});
