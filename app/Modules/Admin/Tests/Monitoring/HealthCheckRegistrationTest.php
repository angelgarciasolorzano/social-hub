<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Checks\CacheCheck;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\HorizonCheck;
use Spatie\Health\Checks\Checks\QueueCheck;
use Spatie\Health\Checks\Checks\RedisCheck;
use Spatie\Health\Checks\Checks\ReverbCheck;
use Spatie\Health\Checks\Checks\ScheduleCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Checks\Result;
use Spatie\Health\Facades\Health;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * The cron expressions of the scheduled events whose command contains the given text.
 *
 * @return array<int, string>
 */
function scheduledMonitoringEvents(string $commandFragment): array
{
    return collect(Schedule::events())
        ->filter(fn (Event $event): bool => str_contains($event->command ?? '', $commandFragment))
        ->map(fn (Event $event): string => $event->getExpression())
        ->values()
        ->all();
}

it('registers the health checks of the application outside production', function (): void {
    $registeredCheckClasses = Health::registeredChecks()
        ->map(fn (Check $check): string => $check::class)
        ->all();

    expect($registeredCheckClasses)->toBe([
        DatabaseCheck::class,
        CacheCheck::class,
        RedisCheck::class,
        QueueCheck::class,
        ScheduleCheck::class,
        HorizonCheck::class,
        ReverbCheck::class,
        UsedDiskSpaceCheck::class,
    ]);
});

it('runs the health checks and their heartbeats every minute', function (string $commandFragment): void {
    expect(scheduledMonitoringEvents($commandFragment))->toBe(['* * * * *']);
})->with([
    'checks' => 'health:check',
    'schedule heartbeat' => 'health:schedule-check-heartbeat',
    'queue heartbeat' => 'health:queue-check-heartbeat',
]);

it('writes the heartbeats before running the health checks', function (): void {
    $commandOrder = collect(Schedule::events())
        ->map(fn (Event $event): string => $event->command ?? '')
        ->map(fn (string $command): ?string => match (true) {
            str_contains($command, 'health:schedule-check-heartbeat') => 'schedule heartbeat',
            str_contains($command, 'health:queue-check-heartbeat') => 'queue heartbeat',
            str_contains($command, 'health:check') => 'checks',
            default => null,
        })
        ->filter()
        ->values()
        ->all();

    expect($commandOrder)->toBe(['schedule heartbeat', 'queue heartbeat', 'checks']);
});

it('accepts a schedule heartbeat written a little over a minute ago', function (int $secondsAgo, string $expectedStatus): void {
    $scheduleCheck = Health::registeredChecks()->first(fn (Check $check): bool => $check instanceof ScheduleCheck);

    expect($scheduleCheck)->toBeInstanceOf(ScheduleCheck::class);

    /** @var ScheduleCheck $scheduleCheck */
    cache()->put($scheduleCheck->getCacheKey(), now()->subSeconds($secondsAgo)->getTimestamp());

    expect($scheduleCheck->run()->status->value)->toBe($expectedStatus);
})->with([
    'one minute and a few seconds' => [65, 'ok'],
    'three minutes' => [180, 'failed'],
]);

it('snapshots the Horizon metrics every five minutes', function (): void {
    expect(scheduledMonitoringEvents('horizon:snapshot'))->toBe(['*/5 * * * *']);
});

it('prunes the health and scheduled task history once a day', function (): void {
    $pruneEvent = collect(Schedule::events())
        ->first(fn (Event $event): bool => str_contains($event->command ?? '', 'model:prune'));

    expect($pruneEvent?->getExpression())->toBe('45 3 * * *')
        ->and($pruneEvent?->command)->toContain('HealthCheckResultHistoryItem')
        ->toContain('MonitoredScheduledTaskLogItem');
});

it('stores a failed result when a check fails', function (): void {
    Health::clearChecks()->checks([
        new class extends Check
        {
            public function run(): Result
            {
                return Result::make()->failed('The cache store is unreachable.');
            }
        },
    ]);

    $exitCode = Artisan::call('health:check', ['--no-notification' => true]);

    expect($exitCode)->toBe(0)
        ->and(HealthCheckResultHistoryItem::query()->sole())
        ->status->toBe('failed')
        ->notification_message->toBe('The cache store is unreachable.');
});
