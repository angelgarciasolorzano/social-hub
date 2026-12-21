<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskStatisticsOverview;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;
use Tests\TestCase;

function statisticsOverviewTask(string $name = 'activity-log:purge'): MonitoredScheduledTask
{
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => '0 3 * * *',
        'grace_time_in_minutes' => 5,
    ])->save();

    return $monitoredScheduledTask;
}

/**
 * Record a run of the task the given hours ago.
 *
 * @param  array<string, mixed>  $meta
 */
function statisticsOverviewRun(MonitoredScheduledTask $monitoredScheduledTask, string $type, int $hoursAgo, array $meta = []): void
{
    $monitoredScheduledTaskLogItem = new MonitoredScheduledTaskLogItem;
    $monitoredScheduledTaskLogItem->forceFill([
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => $type,
        'meta' => $meta,
        'created_at' => CarbonImmutable::now()->subHours($hoursAgo),
    ])->save();
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
});

it('shows the figures of the last 7 days and those of the last 30 days when the page passes 30', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $monitoredScheduledTask = statisticsOverviewTask();

    foreach ([1, 2, 3] as $hoursAgo) {
        statisticsOverviewRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, $hoursAgo, ['runtime' => 2.0, 'memory' => 2_097_152]);
    }

    statisticsOverviewRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 5, ['failure_message' => 'Disk full']);
    statisticsOverviewRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 10 * 24, ['runtime' => 12.0, 'memory' => 2_097_152]);

    Livewire::test(ScheduledTaskStatisticsOverview::class, ['taskId' => $monitoredScheduledTask->id])
        ->assertSeeText(['Indicators', 'Success rate', '75%', '3 of 4 runs finished', '2 s', 'Peak: 2 MB', '1 failed', 'Disk full']);

    Livewire::test(ScheduledTaskStatisticsOverview::class, ['taskId' => $monitoredScheduledTask->id, 'days' => 30])
        ->assertSeeText(['80%', '4 of 5 runs finished', '4.5 s', 'Slowest 5%: over 12 s']);
});

it('warns about the runs that never happened, even when all the others finished', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $monitoredScheduledTask = statisticsOverviewTask();
    $monitoredScheduledTask->forceFill(['created_at' => CarbonImmutable::now()->subDays(2)])->save();
    statisticsOverviewRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 1);

    Livewire::test(ScheduledTaskStatisticsOverview::class, ['taskId' => $monitoredScheduledTask->id])
        ->assertSeeText(['100%', '1 of 1 runs finished · 2 did not run', 'No failures · 2 did not run']);
});

it('writes the figures with the decimal comma in Spanish', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    App::setLocale(PreferredLocale::SPANISH->value);
    $monitoredScheduledTask = statisticsOverviewTask();

    foreach ([1, 2] as $hoursAgo) {
        statisticsOverviewRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, $hoursAgo, ['runtime' => 2.0, 'memory' => 1_572_864]);
    }

    statisticsOverviewRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 3);

    Livewire::test(ScheduledTaskStatisticsOverview::class, ['taskId' => $monitoredScheduledTask->id])
        ->assertSeeText(['66,7', '1,5 MB'])
        ->assertDontSeeText(['66.7', '1.5 MB']);
});

it('shows a dash instead of zero for a task without runs in the period', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $monitoredScheduledTask = statisticsOverviewTask();

    Livewire::test(ScheduledTaskStatisticsOverview::class, ['taskId' => $monitoredScheduledTask->id])
        ->assertSeeText(['—', 'No runs in the period', 'No failures in the period', 'No failures'])
        ->assertDontSeeText('0%');
});

it('does not say there were no runs when they recorded no duration or memory', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $monitoredScheduledTask = statisticsOverviewTask();
    statisticsOverviewRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 1);

    Livewire::test(ScheduledTaskStatisticsOverview::class, ['taskId' => $monitoredScheduledTask->id])
        ->assertSeeText(['No duration data', 'No memory data'])
        ->assertDontSeeText('No runs in the period');
});

it('falls back to the last 7 days for any other period', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $monitoredScheduledTask = statisticsOverviewTask();
    statisticsOverviewRun($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 10 * 24);

    $testable = Livewire::test(ScheduledTaskStatisticsOverview::class, ['taskId' => $monitoredScheduledTask->id, 'days' => 365]);

    $component = $testable->instance();

    throw_unless($component instanceof ScheduledTaskStatisticsOverview, LogicException::class, 'The test must resolve the statistics widget.');

    expect($component->period())->toBe(7);
    $testable->assertSeeText('No runs in the period');
});

it('keeps the task of the widget locked', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $monitoredScheduledTask = statisticsOverviewTask();

    Livewire::test(ScheduledTaskStatisticsOverview::class, ['taskId' => $monitoredScheduledTask->id])
        ->set('taskId', statisticsOverviewTask('horizon:snapshot')->id);
})->throws(CannotUpdateLockedPropertyException::class);

it('is only shown to administrators with the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin);

    expect(ScheduledTaskStatisticsOverview::canView())->toBeFalse();

    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    expect(ScheduledTaskStatisticsOverview::canView())->toBeTrue();
});
