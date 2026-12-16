<?php

declare(strict_types=1);

use App\Modules\Admin\Models\MonitoredScheduledTask;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schedule;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask as BaseMonitoredScheduledTask;

function monitoringScheduleEvent(string $commandFragment): Event
{
    $event = collect(Schedule::events())
        ->first(fn (Event $event): bool => str_contains($event->command ?? '', $commandFragment));

    throw_unless($event instanceof Event, LogicException::class, "Nothing scheduled runs {$commandFragment}.");

    return $event;
}

it('is the model the schedule monitor uses, on the same table', function (): void {
    expect(resolve(BaseMonitoredScheduledTask::class)::class)->toBe(MonitoredScheduledTask::class)
        ->and(new MonitoredScheduledTask()->getTable())->toBe(new BaseMonitoredScheduledTask()->getTable());
});

it('keeps recording the runs of a monitored task', function (): void {
    $monitoredScheduledTask = MonitoredScheduledTask::query()->create([
        'name' => 'horizon:snapshot',
        'type' => 'command',
        'cron_expression' => '*/5 * * * *',
        'grace_time_in_minutes' => 5,
    ]);

    event(new ScheduledTaskStarting(monitoringScheduleEvent('horizon:snapshot')));
    $monitoredScheduledTask->refresh();

    expect($monitoredScheduledTask->last_started_at)->not->toBeNull()
        ->and($monitoredScheduledTask->logItems()->count())->toBe(1);
});

it('does not stop the scheduler while the database does not answer', function (): void {
    Exceptions::fake();
    DB::beforeExecuting(static function (): never {
        throw new PDOException('SQLSTATE[HY000] [2002] Connection refused');
    });

    foreach (Schedule::events() as $event) {
        event(new ScheduledTaskStarting($event));
        event(new ScheduledTaskSkipped($event));
    }

    Exceptions::assertReported(PDOException::class);
});

it('does not read the database for a task left out of the monitor', function (): void {
    DB::enableQueryLog();

    event(new ScheduledTaskStarting(monitoringScheduleEvent('monitoring:sync-incidents')));

    expect(DB::getQueryLog())
        ->toBeEmpty();
});
