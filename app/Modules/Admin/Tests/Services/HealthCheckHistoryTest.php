<?php

declare(strict_types=1);

use App\Modules\Admin\Services\HealthCheckHistory;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00'));
});

/**
 * Store the given statuses of a check, one run per hour, the last one at the current hour.
 *
 * @param  list<string>  $statuses
 */
function storeHourlyHealthRuns(string $checkName, array $statuses): void
{
    $count = \count($statuses);

    foreach ($statuses as $index => $status) {
        storeHealthHistoryRun($checkName, $status, [], now()->subHours($count - 1 - $index)->toDateTimeString(), $status === 'ok' ? '' : "The check is {$status}.");
    }
}

it('reads the latest run and since when the check has its current status', function (): void {
    storeHourlyHealthRuns('Redis', ['ok', 'ok', 'failed', 'failed']);

    $healthCheckHistory = resolve(HealthCheckHistory::class);

    expect($healthCheckHistory->latest('Redis')?->status)->toBe('failed')
        ->and($healthCheckHistory->statusSince('Redis')?->toDateTimeString())->toBe('2026-12-14 11:00:00');
});

it('counts the whole history as the current streak when the status never changed', function (): void {
    storeHourlyHealthRuns('Redis', ['ok', 'ok', 'ok']);

    expect(resolve(HealthCheckHistory::class)->statusSince('Redis')?->toDateTimeString())->toBe('2026-12-14 10:00:00');
});

it('reads since when the check has any of several statuses', function (): void {
    storeHourlyHealthRuns('Redis', ['failed', 'ok', 'warning', 'failed', 'crashed']);

    $healthCheckHistory = resolve(HealthCheckHistory::class);

    expect($healthCheckHistory->streakSince('Redis', ['failed', 'crashed', 'warning'])?->toDateTimeString())->toBe('2026-12-14 10:00:00')
        ->and($healthCheckHistory->streakSince('Redis', ['ok']))->toBeNull();
});

it('gives the share of OK runs in the window, without skipped runs or older ones', function (): void {
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-13 10:00:00');
    storeHourlyHealthRuns('Redis', [...array_fill(0, 18, 'ok'), ...array_fill(0, 6, 'failed')]);
    storeHealthHistoryRun('Redis', 'skipped', [], '2026-12-14 11:30:00');

    expect(resolve(HealthCheckHistory::class)->uptimePercentage('Redis', 24))->toBe(75.0);
});

it('lists the status periods newest first with their message and end', function (): void {
    storeHourlyHealthRuns('Redis', ['ok', 'ok', 'failed', 'failed', 'ok']);

    $statusChanges = resolve(HealthCheckHistory::class)->statusChanges('Redis', 7);

    expect(array_map(static fn (array $period): array => [
        $period['status'],
        $period['startedAt']->format('H:i'),
        $period['endedAt']?->format('H:i'),
        $period['message'],
    ], $statusChanges))->toBe([
        ['ok', '12:00', null, null],
        ['failed', '10:00', '12:00', 'The check is failed.'],
        ['ok', '08:00', '10:00', null],
    ]);
});

it('keeps only the newest periods up to the limit', function (): void {
    storeHourlyHealthRuns('Redis', ['ok', 'failed', 'ok', 'failed']);

    expect(array_column(resolve(HealthCheckHistory::class)->statusChanges('Redis', 7, 2), 'status'))->toBe(['failed', 'ok']);
});

it('reads nothing for a check without history and never mixes another check in', function (): void {
    storeHourlyHealthRuns('RedisMemoryUsage', ['failed']);
    storeHourlyHealthRuns('redis', ['failed']);

    $healthCheckHistory = resolve(HealthCheckHistory::class);

    expect($healthCheckHistory->latest('Redis'))->toBeNull()
        ->and($healthCheckHistory->statusSince('Redis'))->toBeNull()
        ->and($healthCheckHistory->uptimePercentage('Redis', 24))->toBeNull()
        ->and($healthCheckHistory->statusChanges('Redis', 7))
        ->toBeEmpty();
});
