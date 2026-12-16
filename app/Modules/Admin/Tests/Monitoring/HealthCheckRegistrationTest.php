<?php

declare(strict_types=1);

use App\Modules\Admin\Checks\DatabaseBackupsCheck;
use App\Modules\Admin\Checks\ScheduledTasksCheck;
use App\Modules\Admin\Providers\AdminServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Checks\CacheCheck;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\DatabaseSizeCheck;
use Spatie\Health\Checks\Checks\DatabaseTableSizeCheck;
use Spatie\Health\Checks\Checks\DebugModeCheck;
use Spatie\Health\Checks\Checks\EnvironmentCheck;
use Spatie\Health\Checks\Checks\HorizonCheck;
use Spatie\Health\Checks\Checks\OptimizedAppCheck;
use Spatie\Health\Checks\Checks\QueueCheck;
use Spatie\Health\Checks\Checks\RedisCheck;
use Spatie\Health\Checks\Checks\RedisMemoryUsageCheck;
use Spatie\Health\Checks\Checks\ReverbCheck;
use Spatie\Health\Checks\Checks\ScheduleCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Checks\Result;
use Spatie\Health\Facades\Health;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Spatie\ScheduleMonitor\Support\ScheduledTasks\MonitoredScheduledTasks;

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
        RedisMemoryUsageCheck::class,
        DatabaseSizeCheck::class,
        DatabaseTableSizeCheck::class,
        DatabaseBackupsCheck::class,
        ScheduledTasksCheck::class,
    ]);
});

it('adds the debug mode, environment and optimized app checks in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    Health::clearChecks();

    new ReflectionMethod(AdminServiceProvider::class, 'registerHealthChecks')->invoke(new AdminServiceProvider(app()));

    expect(Health::registeredChecks()->map(fn (Check $check): string => $check::class)->slice(-3)->values()->all())
        ->toBe([DebugModeCheck::class, EnvironmentCheck::class, OptimizedAppCheck::class])
        ->and(Health::registeredChecks())->toHaveCount(16);
});

it('runs every check every minute so the health page always shows its last result', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:07:00'));

    expect(Health::registeredChecks()->reject(fn (Check $check): bool => $check->shouldRun())->all())
        ->toBeEmpty();
});

it('warns about the disk above 70 percent and fails above 90 percent', function (): void {
    $diskSpaceCheck = Health::registeredChecks()->first(fn (Check $check): bool => $check instanceof UsedDiskSpaceCheck);

    expect($diskSpaceCheck)->toBeInstanceOf(UsedDiskSpaceCheck::class);

    /** @var UsedDiskSpaceCheck $diskSpaceCheck */
    expect(new ReflectionProperty(UsedDiskSpaceCheck::class, 'warningThreshold')->getValue($diskSpaceCheck))->toBe(70)
        ->and(new ReflectionProperty(UsedDiskSpaceCheck::class, 'errorThreshold')->getValue($diskSpaceCheck))->toBe(90);
});

it('takes the thresholds from the monitoring configuration', function (): void {
    config()->set('module.admin_monitoring.health.disk_warning_percentage', 60);
    config()->set('module.admin_monitoring.health.redis_memory_failure_mb', 1024);
    config()->set('module.admin_monitoring.health.table_max_size_mb', ['activity_log' => 2000]);
    Health::clearChecks();
    new ReflectionMethod(AdminServiceProvider::class, 'registerHealthChecks')->invoke(new AdminServiceProvider(app()));

    $checks = Health::registeredChecks();
    $diskSpaceCheck = $checks->first(fn (Check $check): bool => $check instanceof UsedDiskSpaceCheck);
    $redisMemoryCheck = $checks->first(fn (Check $check): bool => $check instanceof RedisMemoryUsageCheck);
    $tableSizeCheck = $checks->first(fn (Check $check): bool => $check instanceof DatabaseTableSizeCheck);

    expect(new ReflectionProperty(UsedDiskSpaceCheck::class, 'warningThreshold')->getValue($diskSpaceCheck))->toBe(60)
        ->and(new ReflectionProperty(RedisMemoryUsageCheck::class, 'failWhenAboveMb')->getValue($redisMemoryCheck))->toBe(1024.0)
        ->and(new ReflectionProperty(DatabaseTableSizeCheck::class, 'checkingTables')->getValue($tableSizeCheck))->toBe(['activity_log' => 2000]);
});

it('fails the backups check when the newest backup is older than 26 hours', function (int $hoursAgo, string $expectedStatus): void {
    Storage::fake('backups');
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00'));
    $backupPath = config('backup.backup.name').'/database-backup.zip';
    Storage::disk('backups')->put($backupPath, 'backup archive');
    touch(Storage::disk('backups')->path($backupPath), CarbonImmutable::now()->subHours($hoursAgo)->getTimestamp());

    $backupsCheck = Health::registeredChecks()->first(fn (Check $check): bool => $check instanceof DatabaseBackupsCheck);

    expect($backupsCheck)->toBeInstanceOf(DatabaseBackupsCheck::class);

    /** @var DatabaseBackupsCheck $backupsCheck */
    expect($backupsCheck->run()->status->value)->toBe($expectedStatus)
        ->and($backupsCheck->getName())->toBe('Backups');
})->with([
    'made 25 hours ago' => [25, 'ok'],
    'made 27 hours ago' => [27, 'failed'],
]);

it('fails the backups check when the backup disk holds no backup', function (): void {
    Storage::fake('backups');

    $backupsCheck = Health::registeredChecks()->first(fn (Check $check): bool => $check instanceof DatabaseBackupsCheck);

    /** @var DatabaseBackupsCheck $backupsCheck */
    expect($backupsCheck->run()->getNotificationMessage())->toBe('No backups found');
});

it('lists the backup disk once per hour and keeps its result in between', function (): void {
    Storage::fake('backups');
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00'));

    $backupsCheck = Health::registeredChecks()->first(fn (Check $check): bool => $check instanceof DatabaseBackupsCheck);

    /** @var DatabaseBackupsCheck $backupsCheck */
    $firstResult = $backupsCheck->run();
    Storage::disk('backups')->put(config('backup.backup.name').'/database-backup.zip', 'backup archive');
    $this->travel(59)->minutes();
    $cachedResult = $backupsCheck->run();
    $this->travel(2)->minutes();

    expect($firstResult->status->value)->toBe('failed')
        ->and($cachedResult->status->value)->toBe('failed')
        ->and($cachedResult->getNotificationMessage())->toBe('No backups found')
        ->and($cachedResult->meta)->toBe($firstResult->meta)
        ->and($backupsCheck->run()->status->value)->toBe('ok');
});

it('does not keep the result of a backups check that throws', function (): void {
    Storage::shouldReceive('disk')->with('backups')->twice()->andThrow(new RuntimeException('NoSuchBucket'));

    $backupsCheck = Health::registeredChecks()->first(fn (Check $check): bool => $check instanceof DatabaseBackupsCheck);

    /** @var DatabaseBackupsCheck $backupsCheck */
    expect(fn (): Result => $backupsCheck->run())->toThrow(RuntimeException::class)
        ->and(fn (): Result => $backupsCheck->run())->toThrow(RuntimeException::class)
        ->and(Cache::has(DatabaseBackupsCheck::RESULT_CACHE_KEY))->toBeFalse();
});

it('runs the health checks and their heartbeats every minute', function (string $commandFragment): void {
    expect(scheduledMonitoringEvents($commandFragment))->toBe(['* * * * *']);
})->with([
    'checks' => 'health:check',
    'schedule heartbeat' => 'health:schedule-check-heartbeat',
    'queue heartbeat' => 'health:queue-check-heartbeat',
    'incidents' => 'monitoring:sync-incidents',
]);

it('writes the heartbeats before running the health checks and syncs the incidents after them', function (): void {
    $commandOrder = collect(Schedule::events())
        ->map(fn (Event $event): string => $event->command ?? '')
        ->map(fn (string $command): ?string => match (true) {
            str_contains($command, 'health:schedule-check-heartbeat') => 'schedule heartbeat',
            str_contains($command, 'health:queue-check-heartbeat') => 'queue heartbeat',
            str_contains($command, 'health:check') => 'checks',
            str_contains($command, 'monitoring:sync-incidents') => 'incidents',
            default => null,
        })
        ->filter()
        ->values()
        ->all();

    expect($commandOrder)->toBe(['schedule heartbeat', 'queue heartbeat', 'checks', 'incidents']);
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

it('prunes the health and scheduled task history, the health summaries, the old incidents and the old reports once a day', function (): void {
    $pruneEvent = collect(Schedule::events())
        ->first(fn (Event $event): bool => str_contains($event->command ?? '', 'model:prune'));

    expect($pruneEvent?->getExpression())->toBe('45 3 * * *')
        ->and($pruneEvent?->command)->toContain('HealthCheckResultHistoryItem')
        ->toContain('MonitoredScheduledTaskLogItem')
        ->toContain('HealthCheckDailySummary')
        ->toContain('MonitoringIncident')
        ->toContain('MonitoringReport');
});

it('summarizes the health checks once a day before the history is pruned, keeping its output', function (): void {
    $events = collect(Schedule::events());
    $summaryEvent = $events->first(fn (Event $event): bool => str_contains($event->command ?? '', 'health:summarize-daily'));
    $commandOrder = $events
        ->map(fn (Event $event): string => $event->command ?? '')
        ->filter(fn (string $command): bool => str_contains($command, 'health:summarize-daily') || str_contains($command, 'model:prune'))
        ->map(fn (string $command): string => str_contains($command, 'model:prune') ? 'prune' : 'summary')
        ->values()
        ->all();

    throw_unless($summaryEvent instanceof Event, LogicException::class, 'The health summary is not scheduled.');

    expect($summaryEvent->getExpression())->toBe('40 3 * * *')
        ->and(resolve(MonitoredScheduledTasks::class)->getStoreOutputInDb($summaryEvent))->toBeTrue()
        ->and($commandOrder)->toBe(['summary', 'prune']);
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

it('prunes the failed queue jobs older than 30 days once a day, keeping its output', function (): void {
    $failedJobsPruneEvent = collect(Schedule::events())
        ->first(fn (Event $event): bool => str_contains($event->command ?? '', 'queue:prune-failed'));

    throw_unless($failedJobsPruneEvent instanceof Event, LogicException::class, 'The failed jobs prune is not scheduled.');

    expect($failedJobsPruneEvent->getExpression())->toBe('50 3 * * *')
        ->and($failedJobsPruneEvent->command)->toContain('--hours=720')
        ->and(resolve(MonitoredScheduledTasks::class)->getMonitorName($failedJobsPruneEvent))->toBe('failed-jobs-prune')
        ->and(resolve(MonitoredScheduledTasks::class)->getStoreOutputInDb($failedJobsPruneEvent))->toBeTrue();
});

it('sends the weekly digest on Mondays at 08:00, keeping its output', function (): void {
    $digestEvent = collect(Schedule::events())
        ->first(fn (Event $event): bool => str_contains($event->command ?? '', 'monitoring:send-weekly-digest'));

    throw_unless($digestEvent instanceof Event, LogicException::class, 'The weekly digest is not scheduled.');

    expect($digestEvent->getExpression())->toBe('0 8 * * 1')
        ->and($digestEvent->withoutOverlapping)->toBeTrue()
        ->and(resolve(MonitoredScheduledTasks::class)->getStoreOutputInDb($digestEvent))->toBeTrue();
});
