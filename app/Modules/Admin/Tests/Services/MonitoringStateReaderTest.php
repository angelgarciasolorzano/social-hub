<?php

declare(strict_types=1);

use App\Modules\Admin\Checks\ScheduledTasksCheck;
use App\Modules\Admin\Data\MonitoringStateData;
use App\Modules\Admin\Enums\MonitoringState;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Services\MonitoringStateReader;
use App\Modules\Admin\Services\ScheduledTaskRunner;
use Carbon\CarbonImmutable;
use Spatie\Health\Checks\Checks\RedisCheck;
use Spatie\Health\Facades\Health;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
    Health::clearChecks()->checks([RedisCheck::new(), ScheduledTasksCheck::new()]);
});

/**
 * Store the given statuses of a check, one run per minute, the last one the given minutes ago.
 *
 * @param  list<string>  $statuses
 */
function storeMinutelyHealthRuns(string $checkName, array $statuses, int $lastRunMinutesAgo = 0): void
{
    $count = \count($statuses);

    foreach ($statuses as $index => $status) {
        $createdAt = now()->subMinutes($count - 1 - $index + $lastRunMinutesAgo)->toDateTimeString();

        storeHealthHistoryRun($checkName, $status, [], $createdAt, $status === 'ok' ? '' : "The check is {$status}.");
    }
}

/**
 * Register a daily task at 03:30 with the given times of its last runs.
 *
 * @param  array<model-property<MonitoredScheduledTask>, string>  $lastRuns
 */
function storeDailyTask(array $lastRuns): MonitoredScheduledTask
{
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => 'database-backup',
        'type' => 'job',
        'cron_expression' => '30 3 * * *',
        'grace_time_in_minutes' => 5,
        'created_at' => now()->subWeek(),
        ...array_map(static fn (string $time): CarbonImmutable => CarbonImmutable::parse($time), $lastRuns),
    ])->save();

    return $monitoredScheduledTask;
}

/**
 * Store a failed run of the task with its message.
 *
 * @param  array<string, mixed>  $meta
 */
function storeTaskFailure(MonitoredScheduledTask $monitoredScheduledTask, array $meta): void
{
    MonitoredScheduledTaskLogItem::query()->create([
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => MonitoredScheduledTaskLogItem::TYPE_FAILED,
        'meta' => $meta,
    ]);
}

/**
 * The state of the only target of the given type.
 */
function monitoringStateOf(MonitoringTargetType $monitoringTargetType): MonitoringStateData
{
    $states = array_values(array_filter(
        resolve(MonitoringStateReader::class)->read(),
        static fn (MonitoringStateData $monitoringStateData): bool => $monitoringStateData->targetType === $monitoringTargetType,
    ));

    expect($states)->toHaveCount(1);

    return $states[0];
}

it('needs two runs in a row to know the state of a check', function (array $statuses, MonitoringState $monitoringState): void {
    /** @var list<string> $statuses */
    storeMinutelyHealthRuns('Redis', $statuses);

    expect(monitoringStateOf(MonitoringTargetType::HealthCheck)->state)->toBe($monitoringState);
})->with([
    'two failures' => [['ok', 'failed', 'failed'], MonitoringState::Failing],
    'a failure and a crash' => [['ok', 'failed', 'crashed'], MonitoringState::Failing],
    'two warnings' => [['ok', 'warning', 'warning'], MonitoringState::Warning],
    'a warning and a failure' => [['ok', 'warning', 'failed'], MonitoringState::Warning],
    'two OK runs after a failure' => [['failed', 'ok', 'ok'], MonitoringState::Healthy],
    'one failure after OK runs' => [['ok', 'ok', 'failed'], MonitoringState::Unknown],
    'one failure between OK runs' => [['ok', 'failed', 'ok'], MonitoringState::Unknown],
    'one OK run after failures' => [['failed', 'failed', 'ok'], MonitoringState::Unknown],
    'a skipped run' => [['failed', 'failed', 'skipped'], MonitoringState::Unknown],
    'only one run' => [['failed'], MonitoringState::Unknown],
    'no runs' => [[], MonitoringState::Unknown],
]);

it('uses the configured number of runs in a row', function (): void {
    config()->set('module.admin_monitoring.incidents.runs_to_open', 3);
    storeMinutelyHealthRuns('Redis', ['ok', 'failed', 'failed']);

    expect(monitoringStateOf(MonitoringTargetType::HealthCheck)->state)->toBe(MonitoringState::Unknown);
});

it('does not know the state of a check whose last run is old', function (int $minutesAgo, MonitoringState $monitoringState): void {
    storeMinutelyHealthRuns('Redis', ['failed', 'failed'], $minutesAgo);

    expect(monitoringStateOf(MonitoringTargetType::HealthCheck)->state)->toBe($monitoringState);
})->with([
    'five minutes ago' => [5, MonitoringState::Failing],
    'six minutes ago' => [6, MonitoringState::Unknown],
]);

it('says what a check reported and since when it has a problem', function (): void {
    storeMinutelyHealthRuns('Redis', ['ok', 'warning', 'failed', 'failed']);

    $monitoringStateData = monitoringStateOf(MonitoringTargetType::HealthCheck);

    expect($monitoringStateData->targetKey)->toBe('Redis')
        ->and($monitoringStateData->message)->toBe('The check is failed.')
        ->and($monitoringStateData->since?->toDateTimeString())->toBe('2026-12-16 11:58:00');
});

it('gives neither a message nor a start to a healthy check', function (): void {
    storeMinutelyHealthRuns('Redis', ['failed', 'ok', 'ok']);

    $monitoringStateData = monitoringStateOf(MonitoringTargetType::HealthCheck);

    expect($monitoringStateData->message)->toBeNull()
        ->and($monitoringStateData->since)->toBeNull();
});

it('leaves out the scheduled tasks check and the checks that are not registered', function (): void {
    storeMinutelyHealthRuns('ScheduledTasks', ['failed', 'failed']);
    storeMinutelyHealthRuns('RemovedCheck', ['failed', 'failed']);

    expect(monitoringStateOf(MonitoringTargetType::HealthCheck)->targetKey)->toBe('Redis');
});

it('reads a failed task with the message of its last scheduled failure', function (): void {
    $monitoredScheduledTask = storeDailyTask(['last_started_at' => '2026-12-16 03:30:00', 'last_failed_at' => '2026-12-16 03:30:10']);
    storeTaskFailure($monitoredScheduledTask, ['failure_message' => 'An older failure']);
    storeTaskFailure($monitoredScheduledTask, ['failure_message' => 'The disk is full']);
    storeTaskFailure($monitoredScheduledTask, ['failure_message' => 'A manual failure', ScheduledTaskRunner::MANUAL_RUN_META_KEY => true]);

    $monitoringStateData = monitoringStateOf(MonitoringTargetType::ScheduledTask);

    expect($monitoringStateData->targetKey)->toBe('database-backup')
        ->and($monitoringStateData->state)->toBe(MonitoringState::Failing)
        ->and($monitoringStateData->message)->toBe('The disk is full')
        ->and($monitoringStateData->since?->toDateTimeString())->toBe('2026-12-16 03:30:10');
});

it('reads a late task as failing since the run it missed', function (): void {
    storeDailyTask(['last_started_at' => '2026-12-15 03:30:00', 'last_finished_at' => '2026-12-15 03:30:10']);

    $monitoringStateData = monitoringStateOf(MonitoringTargetType::ScheduledTask);

    expect($monitoringStateData->state)->toBe(MonitoringState::Failing)
        ->and($monitoringStateData->message)->toBeNull()
        ->and($monitoringStateData->since?->toDateTimeString())->toBe('2026-12-16 03:30:00');
});

it('reads the other states of a task', function (array $lastRuns, MonitoringState $monitoringState): void {
    /** @var array<string, string> $lastRuns */
    storeDailyTask($lastRuns);

    expect(monitoringStateOf(MonitoringTargetType::ScheduledTask)->state)->toBe($monitoringState);
})->with([
    'finished' => [['last_started_at' => '2026-12-16 03:30:00', 'last_finished_at' => '2026-12-16 03:30:10'], MonitoringState::Healthy],
    'running after a failure' => [['last_started_at' => '2026-12-16 03:30:00', 'last_failed_at' => '2026-12-15 03:30:10'], MonitoringState::Unknown],
    'skipped' => [['last_skipped_at' => '2026-12-16 03:30:00'], MonitoringState::Unknown],
    'never ran' => [['created_at' => '2026-12-16 11:00:00'], MonitoringState::Unknown],
]);
