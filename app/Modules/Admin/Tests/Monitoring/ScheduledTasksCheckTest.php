<?php

declare(strict_types=1);

use App\Modules\Admin\Checks\ScheduledTasksCheck;
use Carbon\CarbonImmutable;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00'));
});

/**
 * A task due daily at 03:00, registered a week ago, that last ran today at 03:00 unless told otherwise.
 *
 * @param  array<model-property<MonitoredScheduledTask>, mixed>  $attributes
 */
function checkedTask(string $name, array $attributes = []): MonitoredScheduledTask
{
    $ranAt = CarbonImmutable::now()->setTime(3, 0);

    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => '0 3 * * *',
        'grace_time_in_minutes' => 5,
        'last_started_at' => $ranAt,
        'last_finished_at' => $ranAt->addSeconds(5),
        'created_at' => CarbonImmutable::now()->subWeek(),
        ...$attributes,
    ])->save();

    return $monitoredScheduledTask;
}

it('fails and names the late task', function (): void {
    checkedTask('backup:monitor');
    checkedTask('activity-log:purge', [
        'last_started_at' => CarbonImmutable::now()->subDays(2),
        'last_finished_at' => CarbonImmutable::now()->subDays(2),
    ]);

    $result = (new ScheduledTasksCheck)->run();

    expect($result->status->value)->toBe('failed')
        ->and($result->getShortSummary())->toBe('Needs attention')
        ->and($result->getNotificationMessage())->toBe('Late: activity-log:purge.')
        ->and($result->meta)->toBe(['monitored' => 2, 'late' => ['activity-log:purge'], 'failed' => []]);
});

it('fails while the last run of a task failed and recovers once it finishes', function (): void {
    $monitoredScheduledTask = checkedTask('backup:monitor', ['last_failed_at' => CarbonImmutable::now()->setTime(3, 0, 10)]);

    $failedResult = (new ScheduledTasksCheck)->run();

    $monitoredScheduledTask->forceFill(['last_started_at' => CarbonImmutable::now()->subMinutes(5), 'last_finished_at' => CarbonImmutable::now()->subMinutes(4)])->save();

    $recoveredResult = (new ScheduledTasksCheck)->run();

    expect($failedResult->status->value)->toBe('failed')
        ->and($failedResult->getNotificationMessage())->toBe('Failed: backup:monitor.')
        ->and($recoveredResult->status->value)->toBe('ok');
});

it('names the late and the failed tasks together', function (): void {
    checkedTask('activity-log:purge', ['last_started_at' => null, 'last_finished_at' => null]);
    checkedTask('backup:monitor', ['last_failed_at' => CarbonImmutable::now()->setTime(3, 0, 10)]);

    expect((new ScheduledTasksCheck)->run()->getNotificationMessage())->toBe('Late: activity-log:purge. Failed: backup:monitor.');
});

it('passes with the number of monitored tasks when every task is on time, or when none is monitored', function (): void {
    $emptyResult = (new ScheduledTasksCheck)->run();

    checkedTask('activity-log:purge');
    checkedTask('backup:monitor');

    $healthyResult = (new ScheduledTasksCheck)->run();

    expect($emptyResult->status->value)->toBe('ok')
        ->and($emptyResult->meta['monitored'])->toBe(0)
        ->and($healthyResult->status->value)->toBe('ok')
        ->and($healthyResult->getShortSummary())->toBe('Ok')
        ->and($healthyResult->meta['monitored'])->toBe(2);
});

it('is named so the panel finds its translation', function (): void {
    expect((new ScheduledTasksCheck)->getName())->toBe('ScheduledTasks');
});
