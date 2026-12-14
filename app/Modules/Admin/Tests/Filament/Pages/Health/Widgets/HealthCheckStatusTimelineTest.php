<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Health\Widgets\HealthCheckStatusTimeline;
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

it('shows each status period with how long it lasted, newest first', function (): void {
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 08:00:00');
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-14 09:00:00', 'Could not connect to the database: `SQLSTATE[HY000] [2002]`');
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-14 10:00:00', 'Could not connect to the database: `SQLSTATE[HY000] [2002]`');
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 11:30:00');

    Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Database'])
        ->assertSeeTextInOrder([
            'Status changes',
            'Dec 14, 2026 11:30', 'Ongoing', 'Since 30 minutes ago',
            'Dec 14, 2026 09:00', 'For 2 hours 30 minutes', 'Could not connect to the database',
            'Dec 14, 2026 08:00', 'For 1 hour',
        ]);
});

it('shows a single ongoing period for a check that never changed', function (): void {
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-13 12:00:00');
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 11:00:00');

    Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Database'])
        ->assertSeeText(['Dec 13, 2026 12:00', 'Ongoing', 'Since 1 day ago'])
        ->assertDontSeeText('For ');
});

it('shows the empty state without runs in the last 7 days', function (): void {
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-06 12:00:00', 'Old failure');

    Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Database'])
        ->assertSeeText('No runs in the last 7 days.')
        ->assertDontSeeText('Old failure');
});

it('prints the stored message escaped', function (): void {
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-14 11:00:00', '<script>alert(1)</script>');

    Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Database'])
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('reads only its own check and keeps it locked against a change from the browser', function (): void {
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-14 11:00:00', 'Redis is down');
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 11:00:00');

    $testable = Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Database'])
        ->assertDontSeeText('Redis is down');

    expect(fn (): mixed => $testable->set('checkName', 'Redis'))
        ->toThrow('Cannot update locked property: [checkName]');
});

it('is hidden without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin);

    expect(HealthCheckStatusTimeline::canView())->toBeFalse();
});
