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

/**
 * The entries the timeline prints for the check.
 *
 * @return list<array<string, mixed>>
 */
function healthTimelineEntriesOf(string $checkName): array
{
    $component = Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => $checkName])->instance();
    assert($component instanceof HealthCheckStatusTimeline);

    return $component->getEntries();
}

it('shows each status period with how long it lasted, newest first, the OK ones without details', function (): void {
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 08:00:00');
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-14 09:00:00', 'Could not connect to the database: `SQLSTATE[HY000] [2002]`');
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-14 10:00:00', 'Could not connect to the database: `SQLSTATE[HY000] [2002]`');
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 11:30:00');

    Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Database'])
        ->assertSeeTextInOrder([
            'Status changes',
            'Healthy', 'Dec 14, 2026 11:30', 'Ongoing', 'Since 30 minutes ago',
            'Failed', 'Dec 14, 2026 09:00', 'Total time', '2 hours 30 minutes', 'Message', 'Could not connect to the database',
            'Healthy', 'Dec 14, 2026 08:00', 'Total time', '1 hour',
        ]);

    $entries = healthTimelineEntriesOf('Database');

    expect(array_column($entries, 'tone'))->toBe(['gray', 'danger', 'gray'])
        ->and(array_column($entries, 'detail'))->toBe([null, ['label' => 'Message', 'text' => 'Could not connect to the database: SQLSTATE[HY000] [2002]'], null]);
});

it('shows a repeated failure as one entry with how many times, from when to when and its total time', function (): void {
    foreach (['10:00' => 'failed', '10:10' => 'ok', '10:20' => 'failed', '10:30' => 'ok', '10:40' => 'failed', '10:50' => 'ok'] as $time => $status) {
        storeHealthHistoryRun('Redis', $status, [], "2026-12-14 {$time}:00", $status === 'failed' ? 'Could not connect to Redis.' : '');
    }

    Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Redis'])
        ->assertSeeTextInOrder(['Healthy', 'Failed', '3 times', 'From Dec 14, 2026 10:00 to Dec 14, 2026 10:50', 'Total time', '30 minutes', 'Could not connect to Redis.']);
});

it('shows a single ongoing period for a check that never changed', function (): void {
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-13 12:00:00');
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 11:00:00');

    Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Database'])
        ->assertSeeText(['Dec 13, 2026 12:00', 'Ongoing', 'Since 1 day ago'])
        ->assertDontSeeText('Total time');
});

it('shows the empty state without runs in the last 7 days', function (): void {
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-06 12:00:00', 'Old failure');

    Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Database'])
        ->assertSeeText('No runs in the last 7 days.')
        ->assertDontSeeText('Old failure');
});

it('shows a period that could not be checked without a message', function (): void {
    storeHealthHistoryRun('Backups', 'crashed', [], '2026-12-14 11:00:00');

    Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Backups'])
        ->assertOk()
        ->assertSeeText('Dec 14, 2026 11:00')
        ->assertDontSeeText('Message');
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
