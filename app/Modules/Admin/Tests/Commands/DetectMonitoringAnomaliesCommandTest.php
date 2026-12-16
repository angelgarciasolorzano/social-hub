<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringIncidentKind;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Modules\Admin\Models\MonitoredScheduledTask;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;
use Spatie\ScheduleMonitor\Support\ScheduledTasks\MonitoredScheduledTasks;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
});

/**
 * A critical task with five runs of 20 seconds.
 */
function backupTaskWithUsualRuns(): MonitoredScheduledTask
{
    $monitoredScheduledTask = MonitoredScheduledTask::query()->create([
        'name' => 'database-backup',
        'type' => 'job',
        'cron_expression' => '0 2 * * *',
        'grace_time_in_minutes' => 5,
    ]);

    foreach (range(1, 5) as $run) {
        storeBackupRun($monitoredScheduledTask, 20);
    }

    return $monitoredScheduledTask;
}

function storeBackupRun(MonitoredScheduledTask $monitoredScheduledTask, int $runtime): void
{
    new MonitoredScheduledTaskLogItem()->forceFill([
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => MonitoredScheduledTaskLogItem::TYPE_FINISHED,
        'meta' => ['runtime' => $runtime],
    ])->save();
}

function detectAnomalies(): string
{
    expect(Artisan::call('monitoring:detect-anomalies'))->toBe(0);

    return Artisan::output();
}

it('opens a warning for a slow task, even a critical one, and resolves it after a normal run', function (): void {
    $monitoredScheduledTask = backupTaskWithUsualRuns();
    storeBackupRun($monitoredScheduledTask, 90);

    expect(detectAnomalies())->toContain('Found 1 anomalies.')->toContain('database-backup: ');

    detectAnomalies();
    $monitoringIncident = MonitoringIncident::query()->sole();

    expect($monitoringIncident->kind)->toBe(MonitoringIncidentKind::Anomaly)
        ->and($monitoringIncident->severity)->toBe(MonitoringSeverity::Warning)
        ->and($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Open);

    storeBackupRun($monitoredScheduledTask, 21);

    expect(detectAnomalies())->toContain('Found 0 anomalies.');

    $monitoringIncident->refresh();

    expect($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Resolved);
});

it('keeps the failure of a slow task apart from its anomaly', function (): void {
    $monitoredScheduledTask = backupTaskWithUsualRuns();
    storeBackupRun($monitoredScheduledTask, 90);
    $monitoringIncident = MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'database-backup')->createOne();

    detectAnomalies();

    expect(MonitoringIncident::query()->unresolved()->count())->toBe(2);

    storeBackupRun($monitoredScheduledTask, 20);
    detectAnomalies();

    expect(MonitoringIncident::query()->unresolved()->sole()->id)->toBe($monitoringIncident->id);
});

it('runs every hour with its output kept', function (): void {
    $event = collect(Schedule::events())
        ->first(static fn (Event $event): bool => str_contains($event->command ?? '', 'monitoring:detect-anomalies'));

    throw_unless($event instanceof Event, LogicException::class, 'The anomalies are not scheduled.');

    expect($event->getExpression())->toBe('10 * * * *')
        ->and(resolve(MonitoredScheduledTasks::class)->getStoreOutputInDb($event))->toBeTrue();
});

it('shows up in the scheduled tasks with its translated name', function (PreferredLocale $preferredLocale): void {
    app()->setLocale($preferredLocale->value);
    Artisan::call('schedule-monitor:sync');

    $monitoredScheduledTask = MonitoredScheduledTask::query()->where('name', 'monitoring:detect-anomalies')->sole();

    expect(ScheduledTasksTable::taskLabel($monitoredScheduledTask))
        ->toBe(translatedTextIn($preferredLocale, 'admin/monitoring.scheduled_tasks.tasks.monitoring_detect_anomalies'));
})->with([PreferredLocale::ENGLISH, PreferredLocale::SPANISH]);
