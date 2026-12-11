<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Services\ScheduledTaskRunner;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00'));
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
});

function historyTask(string $name): MonitoredScheduledTask
{
    return MonitoredScheduledTask::query()->create([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => '0 3 * * *',
        'grace_time_in_minutes' => 5,
    ]);
}

/**
 * @param  array<string, mixed>  $meta
 */
function historyRunLog(MonitoredScheduledTask $monitoredScheduledTask, string $type, string $createdAt, array $meta = []): void
{
    MonitoredScheduledTaskLogItem::query()->create([
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => $type,
        'meta' => $meta,
        'created_at' => CarbonImmutable::parse($createdAt),
    ]);
}

/**
 * The scheduled tasks page with the history of the given task open.
 *
 * @return Testable<ScheduledTasks>
 */
function openHistoryOf(MonitoredScheduledTask $monitoredScheduledTask): Testable
{
    return Livewire::test(ScheduledTasks::class)->call('mountAction', 'history', [], [
        'table' => true,
        'recordKey' => FilamentTableRecords::recordKey($monitoredScheduledTask),
    ]);
}

it('lists the runs of the task newest first with their result, time, duration and memory', function (): void {
    $monitoredScheduledTask = historyTask('activity-log:purge');
    historyRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_STARTING, '2026-12-08 03:00:00', ['memory' => 20971520]);
    historyRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-08 03:00:04', ['runtime' => 4.2, 'memory' => 20971520, 'exit_code' => 0]);
    historyRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_SKIPPED, '2026-12-09 03:00:00');

    openHistoryOf($monitoredScheduledTask)
        ->__call('assertMountedActionModalSee', [['History of Activity log cleanup', 'Skipped', 'Dec 9, 2026 03:00', 'Finished', 'Dec 8, 2026 03:00', '4.2 s', '20 MB']]);

    openHistoryOf($monitoredScheduledTask)->assertSeeInOrder(['Skipped', 'Finished']);
});

it('shows the error of a failed run and a start without an end as running', function (): void {
    $monitoredScheduledTask = historyTask('backup:monitor');
    historyRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_STARTING, '2026-12-09 03:00:00');
    historyRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, '2026-12-09 03:00:02', ['failure_message' => 'The backup disk is not reachable']);
    historyRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_STARTING, '2026-12-10 11:59:00');

    openHistoryOf($monitoredScheduledTask)
        ->__call('assertMountedActionModalSee', [['Running', 'Failed', 'Error', 'The backup disk is not reachable']]);
});

it('marks the runs an administrator started from the panel', function (): void {
    $monitoredScheduledTask = historyTask('backup:monitor');
    historyRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-09 03:00:02', ['runtime' => 1.5]);

    openHistoryOf($monitoredScheduledTask)->__call('assertMountedActionModalDontSee', ['Manual run']);

    historyRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, '2026-12-10 10:00:00', [ScheduledTaskRunner::MANUAL_RUN_META_KEY => true, 'exit_code' => 1]);

    openHistoryOf($monitoredScheduledTask)->__call('assertMountedActionModalSee', [['Manual run', 'Failed', 'Exit code']]);
});

it('shows the empty state for a task without runs and never the runs of other tasks', function (): void {
    $monitoredScheduledTask = historyTask('activity-log:purge');
    $otherTask = historyTask('backup:monitor');
    historyRunLog($otherTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, '2026-12-09 03:00:02', ['failure_message' => 'Another task failed']);

    openHistoryOf($monitoredScheduledTask)
        ->__call('assertMountedActionModalSee', ['This task has not run yet.'])
        ->__call('assertMountedActionModalDontSee', ['Another task failed']);
});
