<?php

declare(strict_types=1);

use App\Modules\Admin\Services\ScheduledTaskMonitor;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Schedule;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;
use Spatie\ScheduleMonitor\Support\ScheduledTasks\MonitoredScheduledTasks;

/**
 * The scheduled event whose command contains the given text.
 */
function scheduledEventRunning(string $commandFragment): Event
{
    $scheduledEvent = collect(Schedule::events())
        ->first(static fn (Event $event): bool => str_contains($event->command ?? '', $commandFragment));

    throw_unless($scheduledEvent instanceof Event, LogicException::class, "No scheduled event runs {$commandFragment}.");

    return $scheduledEvent;
}

/**
 * Save a finished run of a monitored task with the given meta.
 *
 * @param  array<string, mixed>  $meta
 */
function savedRunWithMeta(array $meta): MonitoredScheduledTaskLogItem
{
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => 'horizon:snapshot',
        'type' => 'command',
        'cron_expression' => '*/5 * * * *',
        'grace_time_in_minutes' => 5,
    ])->save();

    $monitoredScheduledTaskLogItem = new MonitoredScheduledTaskLogItem;
    $monitoredScheduledTaskLogItem->forceFill([
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => MonitoredScheduledTaskLogItem::TYPE_FINISHED,
        'meta' => $meta,
    ])->save();

    return $monitoredScheduledTaskLogItem->refresh();
}

it('keeps the output of the scheduled commands in the run history and captures it', function (string $commandFragment): void {
    $scheduledEvent = scheduledEventRunning($commandFragment);

    expect(resolve(MonitoredScheduledTasks::class)->getStoreOutputInDb($scheduledEvent))->toBeTrue()
        ->and($scheduledEvent->output)->not->toBe($scheduledEvent->getDefaultOutput());
})->with([
    'backup monitor' => ['backup:monitor'],
    'horizon snapshot' => ['horizon:snapshot'],
    'monitoring history prune' => ['model:prune'],
    'activity log purge' => ['activity-log:purge'],
    'trusted devices purge' => ['trusted-devices:purge'],
]);

it('cuts an output longer than the limit and marks it as cut', function (): void {
    $monitoredScheduledTaskLogItem = savedRunWithMeta([
        'runtime' => 1.5,
        'output' => str_repeat('é', ScheduledTaskMonitor::OUTPUT_LIMIT).'tail',
    ]);

    expect($monitoredScheduledTaskLogItem->meta['output'] ?? null)->toBe(str_repeat('é', ScheduledTaskMonitor::OUTPUT_LIMIT))
        ->and($monitoredScheduledTaskLogItem->meta[ScheduledTaskMonitor::OUTPUT_TRUNCATED_META_KEY] ?? null)->toBeTrue()
        ->and($monitoredScheduledTaskLogItem->meta['runtime'] ?? null)->toBe(1.5);
});

it('keeps an output within the limit and a run without output as they are', function (array $meta): void {
    /** @var array<string, mixed> $meta */
    expect(savedRunWithMeta($meta)->meta)->toBe($meta);
})->with([
    'output at the limit' => [['output' => str_repeat('a', ScheduledTaskMonitor::OUTPUT_LIMIT)]],
    'no output' => [['runtime' => 2.5]],
]);
