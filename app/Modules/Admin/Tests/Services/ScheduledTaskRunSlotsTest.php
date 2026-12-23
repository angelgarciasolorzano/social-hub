<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\ScheduledTaskRunSlotStatus;
use App\Modules\Admin\Services\ScheduledTaskRunSlots;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
});

/**
 * Register a monitored task, by default a daily one at 03:00 with five minutes of grace registered two months ago.
 *
 * @param  array<model-property<MonitoredScheduledTask>, mixed>  $attributes
 */
function slotTask(array $attributes = []): MonitoredScheduledTask
{
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => 'activity-log:purge',
        'type' => 'command',
        'cron_expression' => '0 3 * * *',
        'grace_time_in_minutes' => 5,
        'created_at' => now()->subMonths(2),
        ...$attributes,
    ])->save();

    return $monitoredScheduledTask;
}

/**
 * Record log items of the task, each type with its time.
 *
 * @param  list<array{string, string}>  $logItems
 */
function slotHistory(MonitoredScheduledTask $monitoredScheduledTask, array $logItems): void
{
    foreach ($logItems as [$type, $createdAt]) {
        MonitoredScheduledTaskLogItem::query()->create([
            'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
            'type' => $type,
            'meta' => [],
            'created_at' => CarbonImmutable::parse($createdAt, 'UTC'),
        ]);
    }
}

/**
 * The status of the last due times of the task, keyed by due time, oldest first.
 *
 * @return array<string, string>
 */
function slotStatuses(MonitoredScheduledTask $monitoredScheduledTask, int $count): array
{
    $statuses = [];

    foreach (resolve(ScheduledTaskRunSlots::class)->lastSlots($monitoredScheduledTask, $count) as $scheduledTaskRunSlotData) {
        $statuses[$scheduledTaskRunSlotData->dueAt] = $scheduledTaskRunSlotData->status->value;
    }

    return $statuses;
}

it('tells a run that failed from one that never happened', function (): void {
    $monitoredScheduledTask = slotTask();
    slotHistory($monitoredScheduledTask, [
        ['starting', '2026-12-07 03:00:01'],
        ['finished', '2026-12-07 03:00:05'],
        ['starting', '2026-12-08 03:00:01'],
        ['failed', '2026-12-08 03:00:05'],
        ['skipped', '2026-12-10 03:00:01'],
    ]);

    expect(slotStatuses($monitoredScheduledTask, 4))->toBe([
        '2026-12-07T03:00:00+00:00' => 'finished',
        '2026-12-08T03:00:00+00:00' => 'failed',
        '2026-12-09T03:00:00+00:00' => 'missed',
        '2026-12-10T03:00:00+00:00' => 'skipped',
    ]);
});

it('keeps the failure of a due time when the task is run again by hand', function (): void {
    $monitoredScheduledTask = slotTask();
    slotHistory($monitoredScheduledTask, [
        ['starting', '2026-12-10 03:00:01'],
        ['failed', '2026-12-10 03:00:05'],
        ['starting', '2026-12-10 09:00:00'],
        ['finished', '2026-12-10 09:00:05'],
    ]);

    expect(slotStatuses($monitoredScheduledTask, 1))->toBe(['2026-12-10T03:00:00+00:00' => 'failed']);
});

it('keeps the start, duration and error of the run that decided the status, and none for a missed one', function (): void {
    $monitoredScheduledTask = slotTask();

    foreach ([
        ['starting', '03:00:01', []],
        ['failed', '03:00:05', ['runtime' => 4.2, 'failure_message' => 'Disk full']],
        ['starting', '09:00:00', []],
        ['finished', '09:00:05', ['runtime' => 5]],
    ] as [$type, $time, $meta]) {
        MonitoredScheduledTaskLogItem::query()->create([
            'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
            'type' => $type,
            'meta' => $meta,
            'created_at' => CarbonImmutable::parse("2026-12-10 {$time}", 'UTC'),
        ]);
    }

    [$missedSlot, $failedSlot] = resolve(ScheduledTaskRunSlots::class)->lastSlots($monitoredScheduledTask, 2);

    expect($failedSlot->startedAt)->toBe('2026-12-10T03:00:01+00:00')
        ->and($failedSlot->runtimeInSeconds)->toBe(4.2)
        ->and($failedSlot->failureMessage)->toBe('Disk full')
        ->and([$missedSlot->startedAt, $missedSlot->runtimeInSeconds, $missedSlot->failureMessage])->toBe([null, null, null]);
});

it('gives a run that ends after the next due time to the due time it started in', function (): void {
    $monitoredScheduledTask = slotTask(['cron_expression' => '0 * * * *']);
    slotHistory($monitoredScheduledTask, [
        ['starting', '2026-12-10 09:00:01'],
        ['finished', '2026-12-10 10:20:00'],
    ]);

    expect(slotStatuses($monitoredScheduledTask, 4))->toBe([
        '2026-12-10T09:00:00+00:00' => 'finished',
        '2026-12-10T10:00:00+00:00' => 'missed',
        '2026-12-10T11:00:00+00:00' => 'missed',
        '2026-12-10T12:00:00+00:00' => 'pending',
    ]);
});

it('marks only the latest start without an end as running', function (): void {
    $monitoredScheduledTask = slotTask(['cron_expression' => '0 * * * *']);
    slotHistory($monitoredScheduledTask, [
        ['starting', '2026-12-10 11:00:01'],
        ['starting', '2026-12-10 12:00:00'],
    ]);

    expect(slotStatuses($monitoredScheduledTask, 2))->toBe([
        '2026-12-10T11:00:00+00:00' => 'no_data',
        '2026-12-10T12:00:00+00:00' => 'running',
    ]);
});

it('waits for the grace time before saying that a run never happened', function (string $now, string $expectedStatus): void {
    $monitoredScheduledTask = slotTask();
    $this->travelTo(CarbonImmutable::parse($now, 'UTC'));

    expect(slotStatuses($monitoredScheduledTask, 1))->toBe(['2026-12-10T03:00:00+00:00' => $expectedStatus]);
})->with([
    'just due' => ['2026-12-10 03:00:00', 'pending'],
    'within the grace time' => ['2026-12-10 03:04:59', 'pending'],
    'grace time over' => ['2026-12-10 03:05:00', 'missed'],
]);

it('has no data of the time before the task was registered', function (): void {
    $monitoredScheduledTask = slotTask(['created_at' => CarbonImmutable::parse('2026-12-09 10:00:00', 'UTC')]);

    expect(slotStatuses($monitoredScheduledTask, 2))->toBe([
        '2026-12-09T03:00:00+00:00' => 'no_data',
        '2026-12-10T03:00:00+00:00' => 'missed',
    ]);
});

it('has no data of the time whose history is already deleted', function (): void {
    $statuses = slotStatuses(slotTask(), 31);

    expect($statuses['2026-11-10T03:00:00+00:00'])->toBe('no_data')
        ->and($statuses['2026-11-11T03:00:00+00:00'])->toBe('missed');
});

it('reads the due times in the task timezone', function (): void {
    $monitoredScheduledTask = slotTask(['timezone' => 'America/Mexico_City']);
    slotHistory($monitoredScheduledTask, [
        ['starting', '2026-12-10 09:00:01'],
        ['finished', '2026-12-10 09:00:05'],
    ]);

    expect(slotStatuses($monitoredScheduledTask, 1))->toBe(['2026-12-10T09:00:00+00:00' => 'finished']);
});

it('gives no due times for an invalid cron expression', function (): void {
    expect(slotStatuses(slotTask(['cron_expression' => 'not a cron']), 5))
        ->toBeEmpty();
});

it('reads the history of the task, and only its own, with one query', function (): void {
    $monitoredScheduledTask = slotTask();
    slotHistory(slotTask(['name' => 'backup:run']), [['starting', '2026-12-10 03:00:01'], ['finished', '2026-12-10 03:00:05']]);

    DB::enableQueryLog();
    $statuses = slotStatuses($monitoredScheduledTask, 30);
    DB::disableQueryLog();

    expect(DB::getQueryLog())->toHaveCount(1)
        ->and($statuses)->toHaveCount(30)
        ->and($statuses['2026-12-10T03:00:00+00:00'])->toBe('missed');
});

it('counts the same missed runs as the marks, past one chunk of due times', function (): void {
    $monitoredScheduledTask = slotTask(['cron_expression' => '*/5 * * * *']);
    slotHistory($monitoredScheduledTask, [
        ['starting', '2026-12-08 00:00:01'],
        ['finished', '2026-12-08 00:00:05'],
        ['starting', '2026-12-09 10:12:00'],
        ['finished', '2026-12-09 10:12:05'],
        ['skipped', '2026-12-10 11:55:00'],
    ]);

    $missedCounts = resolve(ScheduledTaskRunSlots::class)->missedCountsByDay($monitoredScheduledTask, CarbonImmutable::parse('2026-12-08 00:00:00', 'UTC'));
    $missedMarks = array_filter(slotStatuses($monitoredScheduledTask, 721), static fn (string $status): bool => $status === 'missed');

    expect($missedCounts)->toBe(['2026-12-08' => 287, '2026-12-09' => 287, '2026-12-10' => 143])
        ->and(array_sum($missedCounts))->toBe(count($missedMarks));
});

it('counts no missed runs for an invalid cron expression', function (): void {
    expect(resolve(ScheduledTaskRunSlots::class)->missedCountsByDay(slotTask(['cron_expression' => 'not a cron']), CarbonImmutable::now()->subWeek()))
        ->toBeEmpty();
});

it('names every status in the panel language', function (PreferredLocale $preferredLocale): void {
    App::setLocale($preferredLocale->value);

    foreach (ScheduledTaskRunSlotStatus::cases() as $scheduledTaskRunSlotStatus) {
        expect($scheduledTaskRunSlotStatus->label())
            ->toBe(translatedTextIn($preferredLocale, "admin/monitoring.components.run_strip.results.{$scheduledTaskRunSlotStatus->value}"));
    }
})->with(PreferredLocale::cases());
