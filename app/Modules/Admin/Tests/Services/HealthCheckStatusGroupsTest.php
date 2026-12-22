<?php

declare(strict_types=1);

use App\Modules\Admin\Services\HealthCheckStatusGroups;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00'));
});

/**
 * Store one run per entry, each as `[time, status, message]` on 2026-12-14.
 *
 * @param  list<array{string, string, string}>  $runs
 */
function storeGroupedHealthRuns(string $checkName, array $runs): void
{
    foreach ($runs as [$time, $status, $message]) {
        storeHealthHistoryRun($checkName, $status, [], "2026-12-14 {$time}:00", $message);
    }
}

/**
 * The entries of the check, each as its status, first start, end, times it happened and minutes in all.
 *
 * @return list<array{string, string, string|null, int, int}>
 */
function healthStatusGroupsOf(string $checkName, int $limit = 50): array
{
    return array_map(
        static fn (array $group): array => [
            $group['status'],
            $group['startedAt']->format('H:i'),
            $group['endedAt']?->format('H:i'),
            $group['occurrences'],
            intdiv($group['durationSeconds'], 60),
        ],
        resolve(HealthCheckStatusGroups::class)->forCheck($checkName, 7, $limit),
    );
}

it('puts six equal failures within two hours in one entry with their total duration, its numbers aside', function (): void {
    $runs = [];

    foreach (range(0, 5) as $failure) {
        $minutes = 600 + $failure * 20;
        $runs[] = [sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60), 'failed', "The queue took {$failure}5 seconds."];
        $runs[] = [sprintf('%02d:%02d', intdiv($minutes + 10, 60), ($minutes + 10) % 60), 'ok', ''];
    }

    storeGroupedHealthRuns('Queue', $runs);

    $groups = resolve(HealthCheckStatusGroups::class)->forCheck('Queue', 7);

    expect(healthStatusGroupsOf('Queue'))->toBe([
        ['ok', '11:50', null, 1, 10],
        ['failed', '10:00', '11:50', 6, 60],
    ])
        ->and($groups[1]['message'])->toBe('The queue took 55 seconds.')
        ->and($groups[1]['lastStartedAt']->format('H:i'))->toBe('11:40');
});

it('keeps apart different problems and equal ones an hour or more apart', function (): void {
    storeGroupedHealthRuns('Redis', [
        ['08:00', 'failed', 'Could not connect to Redis.'],
        ['08:10', 'ok', ''],
        ['09:10', 'failed', 'Could not connect to Redis.'],
        ['09:20', 'ok', ''],
        ['09:30', 'failed', 'Redis is out of memory.'],
        ['09:40', 'ok', ''],
        ['09:50', 'warning', 'Redis is out of memory.'],
        ['10:00', 'ok', ''],
    ]);

    expect(array_column(healthStatusGroupsOf('Redis'), 0))->toBe(['ok', 'warning', 'ok', 'failed', 'ok', 'failed', 'ok', 'failed']);
});

it('leaves a repeated problem that is still going on open, counting until now', function (): void {
    storeGroupedHealthRuns('Redis', [
        ['11:00', 'failed', 'Could not connect to Redis.'],
        ['11:10', 'ok', ''],
        ['11:30', 'failed', 'Could not connect to Redis.'],
    ]);

    expect(healthStatusGroupsOf('Redis'))->toBe([['failed', '11:00', null, 2, 40]]);
});

it('does not join a problem across another problem', function (): void {
    storeGroupedHealthRuns('Redis', [
        ['10:00', 'failed', 'Down'],
        ['10:10', 'warning', 'Slow'],
        ['10:20', 'failed', 'Down'],
    ]);

    expect(array_column(healthStatusGroupsOf('Redis'), 0))->toBe(['failed', 'warning', 'failed']);
});

it('applies the limit after putting the entries together', function (): void {
    storeGroupedHealthRuns('Redis', [
        ['09:00', 'ok', ''],
        ['10:00', 'failed', 'Down'],
        ['10:10', 'ok', ''],
        ['10:20', 'failed', 'Down'],
        ['10:30', 'ok', ''],
        ['10:40', 'failed', 'Down'],
        ['10:50', 'ok', ''],
    ]);

    expect(healthStatusGroupsOf('Redis', 3))->toBe([
        ['ok', '10:50', null, 1, 70],
        ['failed', '10:00', '10:50', 3, 30],
        ['ok', '09:00', '10:00', 1, 60],
    ]);
});

it('sums the time in each status until now and finds the longest outage, not the newest', function (): void {
    storeGroupedHealthRuns('Queue', [
        ['02:00', 'ok', ''],
        ['03:00', 'failed', 'The worker did not answer.'],
        ['06:00', 'ok', ''],
        ['10:00', 'warning', 'Slow'],
        ['10:30', 'ok', ''],
        ['11:00', 'crashed', 'Timed out'],
        ['11:20', 'ok', ''],
    ]);

    $summary = resolve(HealthCheckStatusGroups::class)->summary('Queue', 7);

    expect($summary['secondsByStatus'])->toBe(['ok' => (60 + 4 * 60 + 30 + 40) * 60, 'failed' => 3 * 3600, 'warning' => 1800, 'crashed' => 1200]);

    $longestOutage = $summary['longestOutage'] ?? throw new LogicException('The summary has no outage.');

    expect([$longestOutage['startedAt']->format('H:i'), $longestOutage['durationSeconds']])->toBe(['03:00', 3 * 3600]);
});

it('gives an empty summary without runs in the period', function (): void {
    storeGroupedHealthRuns('Redis', [['11:00', 'ok', '']]);

    expect(resolve(HealthCheckStatusGroups::class)->summary('Queue', 7))->toBe(['secondsByStatus' => [], 'longestOutage' => null])
        ->and(resolve(HealthCheckStatusGroups::class)->summary('Redis', 7)['longestOutage'])->toBeNull();
});

it('gives the entries and the summary from one read, equal to reading them apart', function (): void {
    storeGroupedHealthRuns('Queue', [
        ['09:00', 'ok', ''],
        ['10:00', 'failed', 'Down'],
        ['10:10', 'ok', ''],
        ['10:20', 'failed', 'Down'],
        ['11:00', 'ok', ''],
    ]);
    $healthCheckStatusGroups = resolve(HealthCheckStatusGroups::class);

    expect($healthCheckStatusGroups->forCheckWithSummary('Queue', 7, 2))->toEqual([
        'groups' => $healthCheckStatusGroups->forCheck('Queue', 7, 2),
        'summary' => $healthCheckStatusGroups->summary('Queue', 7),
    ]);
});
