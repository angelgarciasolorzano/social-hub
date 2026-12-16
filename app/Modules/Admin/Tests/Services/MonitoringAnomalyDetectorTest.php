<?php

declare(strict_types=1);

use App\Modules\Admin\Data\MonitoringStateData;
use App\Modules\Admin\Database\Factories\HealthCheckDailySummaryFactory;
use App\Modules\Admin\Enums\MonitoringState;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\HealthCheckDailySummary;
use App\Modules\Admin\Models\MonitoredScheduledTask;
use App\Modules\Admin\Services\MonitoringAnomalyDetector;
use Carbon\CarbonImmutable;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
});

/**
 * A daily task whose finished runs took the given seconds, oldest first and the last one today.
 *
 * @param  list<float|int>  $runtimes
 */
function taskWithRuntimes(array $runtimes): MonitoredScheduledTask
{
    $monitoredScheduledTask = MonitoredScheduledTask::query()->create([
        'name' => 'activity-log:purge',
        'type' => 'command',
        'cron_expression' => '30 3 * * *',
        'grace_time_in_minutes' => 5,
    ]);

    foreach ($runtimes as $position => $runtime) {
        storeTaskRuntime($monitoredScheduledTask, $runtime, \count($runtimes) - 1 - $position);
    }

    return $monitoredScheduledTask;
}

/**
 * @param  array<string, mixed>  $meta
 */
function storeTaskRuntime(MonitoredScheduledTask $monitoredScheduledTask, float|int $runtime, int $daysAgo = 0, array $meta = []): void
{
    new MonitoredScheduledTaskLogItem()->forceFill([
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => MonitoredScheduledTaskLogItem::TYPE_FINISHED,
        'meta' => ['runtime' => $runtime, ...$meta],
        'created_at' => CarbonImmutable::now()->subDays($daysAgo),
    ])->save();
}

/**
 * Store the size in MB of the activity log table on each of the given days ago.
 *
 * @param  array<int, float|int>  $sizesByDaysAgo
 */
function storeTableSizes(array $sizesByDaysAgo): void
{
    /** @var HealthCheckDailySummaryFactory $healthCheckDailySummaryFactory */
    $healthCheckDailySummaryFactory = HealthCheckDailySummary::factory();

    foreach ($sizesByDaysAgo as $daysAgo => $size) {
        if ($daysAgo === 0) {
            storeHealthHistoryRun('DatabaseTableSize', 'ok', ['activity_log' => ['name' => 'activity_log', 'actualSize' => $size, 'maxSize' => 500]], now()->toDateTimeString());

            continue;
        }

        $healthCheckDailySummaryFactory->forCheckOn('DatabaseTableSize', CarbonImmutable::today()->subDays($daysAgo))
            ->withMeasurement('table:activity_log', (float) $size)
            ->createOne();
    }
}

function detectedAnomalyState(): MonitoringStateData
{
    $states = resolve(MonitoringAnomalyDetector::class)->detect();

    expect($states)->toHaveCount(1);

    return $states[0];
}

it('finds a task that took much longer than usual, until a normal run', function (): void {
    $monitoredScheduledTask = taskWithRuntimes([18, 20, 22, 20, 20, 90]);

    $monitoringStateData = detectedAnomalyState();

    expect($monitoringStateData->state)->toBe(MonitoringState::Warning)
        ->and($monitoringStateData->targetType)->toBe(MonitoringTargetType::ScheduledTask)
        ->and($monitoringStateData->targetKey)->toBe('activity-log:purge')
        ->and($monitoringStateData->message)->toContain('1 min 30 s')->toContain('20');

    storeTaskRuntime($monitoredScheduledTask, 21);

    expect(detectedAnomalyState()->state)->toBe(MonitoringState::Healthy);
});

it('keeps finding a task that stays slow instead of taking it as the new usual', function (): void {
    taskWithRuntimes([20, 20, 20, 20, 20, 90, 90, 90]);

    expect(detectedAnomalyState()->state)->toBe(MonitoringState::Warning);
});

it('compares a task with its usual duration only when the difference matters and there are enough runs', function (array $runtimes, MonitoringState $monitoringState): void {
    /** @var list<float|int> $runtimes */
    taskWithRuntimes($runtimes);

    expect(detectedAnomalyState()->state)->toBe($monitoringState);
})->with([
    'five times a very short duration' => [[0.1, 0.1, 0.1, 0.1, 0.1, 0.5], MonitoringState::Healthy],
    'much longer but not three times' => [[100, 100, 100, 100, 100, 200], MonitoringState::Healthy],
    'four earlier runs' => [[20, 20, 20, 20, 90], MonitoringState::Unknown],
    'no runs' => [[], MonitoringState::Unknown],
]);

it('leaves the manual runs out', function (): void {
    $monitoredScheduledTask = taskWithRuntimes([20, 20, 20, 20, 20, 20]);
    storeTaskRuntime($monitoredScheduledTask, 500, meta: ['manual' => true]);

    expect(detectedAnomalyState()->state)->toBe(MonitoringState::Healthy);
});

it('finds a table that grew much more than the week before', function (): void {
    storeTableSizes([14 => 100, 7 => 110, 0 => 150]);

    $monitoringStateData = detectedAnomalyState();

    expect($monitoringStateData->state)->toBe(MonitoringState::Warning)
        ->and($monitoringStateData->targetType)->toBe(MonitoringTargetType::HealthCheck)
        ->and($monitoringStateData->targetKey)->toBe('DatabaseTableSize')
        ->and($monitoringStateData->subject)->toBe('activity_log')
        ->and($monitoringStateData->message)->toBe('The activity_log table grew 40 MB in the last 7 days, and 10 MB in the 7 days before.');
});

it('compares a table with the week before only when it grew enough and both weeks have data', function (array $sizesByDaysAgo, MonitoringState $monitoringState): void {
    /** @var array<int, float|int> $sizesByDaysAgo */
    storeTableSizes($sizesByDaysAgo);

    expect(detectedAnomalyState()->state)->toBe($monitoringState);
})->with([
    'twice as much' => [[14 => 100, 7 => 120, 0 => 160], MonitoringState::Healthy],
    'a small table' => [[14 => 1, 7 => 2, 0 => 11], MonitoringState::Healthy],
    'after a prune' => [[14 => 100, 7 => 20, 0 => 30], MonitoringState::Warning],
    'a table that shrank' => [[14 => 100, 7 => 120, 0 => 30], MonitoringState::Healthy],
    'less than 15 days' => [[13 => 100, 7 => 110, 0 => 150], MonitoringState::Unknown],
]);
