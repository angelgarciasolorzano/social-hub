<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Health\Widgets\HealthCheckStatusTimeline;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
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

/**
 * The timeline behind a Livewire test, typed.
 *
 * @param  Testable<HealthCheckStatusTimeline>  $testable
 */
function healthTimelineOf(Testable $testable): HealthCheckStatusTimeline
{
    return $testable->instance();
}

/**
 * Store 17 status periods on 2026-12-14, from 00:00 every 40 minutes: 9 healthy and 8 failures, each with its own
 * message so none join.
 */
function storeSeventeenHealthPeriods(string $checkName): void
{
    foreach (range(0, 16) as $period) {
        $minutes = $period * 40;
        $isFailure = $period % 2 === 1;

        storeHealthHistoryRun(
            $checkName,
            $isFailure ? 'failed' : 'ok',
            [],
            sprintf('2026-12-14 %02d:%02d:00', intdiv($minutes, 60), $minutes % 60),
            $isFailure ? 'Failure '.chr(64 + $period) : '',
        );
    }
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
        ->assertDontSeeText(['Old failure', 'Only problems', 'Show']);
});

it('shows the newest 5 entries and 10 more each time Show more is used', function (): void {
    storeSeventeenHealthPeriods('Redis');

    $testable = Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Redis'])
        ->assertSeeText('Show 10 more');

    expect(healthTimelineOf($testable)->getEntries())->toHaveCount(5);

    $testable->call('showMore')->assertSeeText('Show 2 more');

    expect(healthTimelineOf($testable)->getEntries())->toHaveCount(15);

    $testable->call('showMore')->assertDontSeeText('Show');

    expect(healthTimelineOf($testable)->getEntries())->toHaveCount(17);
});

it('filters only the problems with their count, back to the newest 5', function (): void {
    storeSeventeenHealthPeriods('Redis');

    $testable = Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Redis'])
        ->call('showMore')
        ->call('setFilter', 'problems');

    $component = $testable->instance();
    assert($component instanceof HealthCheckStatusTimeline);

    expect($component->filterCounts())->toBe(['all' => 17, 'problems' => 8])
        ->and(array_unique(array_column($component->getEntries(), 'tone')))->toBe(['danger'])
        ->and($component->getEntries())->toHaveCount(5);

    $testable->assertSeeText('Show 3 more');
    $testable->call('setFilter', 'anything');

    expect(healthTimelineOf($testable)->filter)->toBe('all');
});

it('leaves out the button with 5 entries or fewer', function (): void {
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 08:00:00');
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-14 09:00:00', 'Down');

    Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Database'])
        ->assertSeeText(['All', 'Only problems'])
        ->assertDontSeeText('Show');
});

it('says the share of the time in each status, the longest first, and how long each problem lasted', function (): void {
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 08:00:00');
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-14 09:00:00', 'Down');
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 11:30:00');

    $testable = Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Database']);
    $testable->assertSeeTextInOrder(['Failed 62.5 % (2 hours 30 minutes)', 'Healthy 37.5 % of the time']);

    expect(array_column(healthTimelineOf($testable)->statusShares(), 'percentage'))->toBe([62.5, 37.5]);
});

it('reads the status changes of the history once to show more entries', function (): void {
    storeSeventeenHealthPeriods('Redis');
    $testable = Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Redis']);

    DB::enableQueryLog();
    $testable->call('showMore');
    $historyReads = array_filter(
        DB::getQueryLog(),
        static fn (array $query): bool => str_contains($query['query'], 'health_check_result_history_items') && str_contains($query['query'], 'notification_message'),
    );

    expect($historyReads)->toHaveCount(1);
});

it('puts the entries under today, yesterday and the date', function (): void {
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-12 08:00:00');
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-13 09:00:00', 'Down');
    storeHealthHistoryRun('Database', 'ok', [], '2026-12-14 10:00:00');

    $component = Livewire::test(HealthCheckStatusTimeline::class, ['checkName' => 'Database'])->instance();
    assert($component instanceof HealthCheckStatusTimeline);

    expect(array_column($component->dayGroups(), 'label'))->toBe(['Today', 'Yesterday', 'Dec 12, 2026']);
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
        ->toThrow('Cannot update locked property: [checkName]')
        ->and(fn (): mixed => $testable->set('shown', 50))
        ->toThrow('Cannot update locked property: [shown]');
});

it('is hidden without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin);

    expect(HealthCheckStatusTimeline::canView())->toBeFalse();
});
