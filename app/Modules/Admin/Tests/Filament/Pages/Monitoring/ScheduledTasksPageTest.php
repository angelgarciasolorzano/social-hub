<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Monitoring\ScheduledTasks;
use App\Modules\Admin\Filament\Pages\Monitoring\Tables\ScheduledTasksTable;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Tests\TestCase;

/**
 * A monitored task named `$name`, with the given last start, finish and failure times.
 */
function monitoredScheduledTask(
    string $name,
    ?CarbonImmutable $lastStartedAt = null,
    ?CarbonImmutable $lastFinishedAt = null,
    ?CarbonImmutable $lastFailedAt = null,
): MonitoredScheduledTask {
    return MonitoredScheduledTask::query()->create([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => '0 3 * * *',
        'grace_time_in_minutes' => 5,
        'last_started_at' => $lastStartedAt,
        'last_finished_at' => $lastFinishedAt,
        'last_failed_at' => $lastFailedAt,
    ]);
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00'));
});

it('shows the scheduled tasks page and its navigation to a monitoring reader', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(ScheduledTasks::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeText('Scheduled tasks');
});

it('forbids the scheduled tasks page without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(ScheduledTasks::getUrl(isAbsolute: false))->assertForbidden();
});

it('lists every monitored task by name with the state of its last run', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $now = CarbonImmutable::now();
    $monitoredScheduledTask = monitoredScheduledTask('activity-log:purge', $now->subHour(), $now->subMinutes(59));
    $failedTask = monitoredScheduledTask('backup:monitor', $now->subHour(), $now->subDay(), $now->subMinutes(59));
    $runningTask = monitoredScheduledTask('trusted-devices:purge', $now->subMinute(), $now->subDay());
    $neverRanTask = monitoredScheduledTask('horizon:snapshot');

    $testable = Livewire::test(ScheduledTasks::class)
        ->assertSeeText(['Finished', 'Failed', 'Running', 'Never ran', 'Never']);

    expect(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTask::class))->toBe(array_map(
        FilamentTableRecords::recordKey(...),
        [$monitoredScheduledTask, $failedTask, $neverRanTask, $runningTask],
    ))
        ->and(array_map(
            ScheduledTasksTable::status(...),
            [$monitoredScheduledTask, $failedTask, $runningTask, $neverRanTask],
        ))->toBe(['finished', 'failed', 'running', 'never_ran']);
});

it('explains how to register the tasks when none is monitored', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(ScheduledTasks::class)
        ->assertSeeText('No monitored scheduled tasks')
        ->assertSeeText('schedule-monitor:sync');
});
