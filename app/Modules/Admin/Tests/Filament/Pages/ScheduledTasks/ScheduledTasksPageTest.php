<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Pages\ViewScheduledTask;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * A monitored task named `$name`, daily at 03:00, with the given last start, finish and failure times. It is
 * registered now unless `$registeredAt` says otherwise, so it is only late when registered before 03:00.
 */
function monitoredScheduledTask(
    string $name,
    ?CarbonImmutable $lastStartedAt = null,
    ?CarbonImmutable $lastFinishedAt = null,
    ?CarbonImmutable $lastFailedAt = null,
    ?CarbonImmutable $registeredAt = null,
): MonitoredScheduledTask {
    return MonitoredScheduledTask::query()->create([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => '0 3 * * *',
        'grace_time_in_minutes' => 5,
        'last_started_at' => $lastStartedAt,
        'last_finished_at' => $lastFinishedAt,
        'last_failed_at' => $lastFailedAt,
        'created_at' => $registeredAt ?? CarbonImmutable::now(),
    ]);
}

/**
 * The status column of the scheduled tasks table, bound to the given task.
 *
 * @param  Testable<ScheduledTasks>  $testable
 */
function statusColumnOf(Testable $testable, MonitoredScheduledTask $monitoredScheduledTask): TextColumn
{
    $statusColumn = FilamentTableRecords::table($testable)->getTable()->getColumn('status');

    throw_unless($statusColumn instanceof TextColumn, LogicException::class, 'The scheduled tasks table must have a status text column.');

    return $statusColumn->record($monitoredScheduledTask);
}

/**
 * A log item of the task's run, recorded at the given time.
 *
 * @param  array<string, mixed>  $meta
 */
function scheduledTaskRunLog(MonitoredScheduledTask $monitoredScheduledTask, string $type, CarbonImmutable $createdAt, array $meta = []): MonitoredScheduledTaskLogItem
{
    return MonitoredScheduledTaskLogItem::query()->create([
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => $type,
        'meta' => $meta,
        'created_at' => $createdAt,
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

it('shows the summary, the agenda of today and the table, in that order', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    monitoredScheduledTask('activity-log:purge');

    $this->get(ScheduledTasks::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeInOrder(['1 monitored task', 'Late', 'Next run', 'No runs in 7 days'])
        ->assertSeeInOrder(['Overview', 'What ran, what did not run and what comes next, in the application time.', 'Last run']);
});

it('describes the page under its title and the table in its own header', function (PreferredLocale $preferredLocale): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale($preferredLocale->value);

    Livewire::test(ScheduledTasks::class)->assertSeeTextInOrder([
        translatedTextIn($preferredLocale, 'admin/scheduled-tasks.title'),
        translatedTextIn($preferredLocale, 'admin/scheduled-tasks.description'),
        translatedTextIn($preferredLocale, 'admin/scheduled-tasks.table.heading'),
        translatedTextIn($preferredLocale, 'admin/scheduled-tasks.table.description'),
    ]);
})->with(PreferredLocale::cases());

it('shows the empty overview and the empty table when no task is monitored', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(ScheduledTasks::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeInOrder(['No monitored tasks', 'There is nothing to summarize yet.', 'No monitored scheduled tasks']);
});

it('forbids the scheduled tasks page without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(ScheduledTasks::getUrl(isAbsolute: false))->assertForbidden();
});

it('lists the failed and late tasks first and the rest by name', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $now = CarbonImmutable::now();
    $monitoredScheduledTask = monitoredScheduledTask('activity-log:purge', $now->subHour(), $now->subMinutes(59));
    $failedTask = monitoredScheduledTask('backup:monitor', $now->subHour(), $now->subDay(), $now->subMinutes(59));
    $runningTask = monitoredScheduledTask('trusted-devices:purge', $now->subMinute(), $now->subDay());
    $neverRanTask = monitoredScheduledTask('horizon:snapshot');
    $lateTask = monitoredScheduledTask('queue:prune', $now->subDays(2), $now->subDays(2), registeredAt: $now->subWeek());

    $testable = Livewire::test(ScheduledTasks::class)
        ->assertSeeText(['Failed', 'Late', 'Finished', 'Never ran', 'Running', 'Never']);

    expect(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTask::class))->toBe(array_map(
        FilamentTableRecords::recordKey(...),
        [$failedTask, $lateTask, $monitoredScheduledTask, $neverRanTask, $runningTask],
    ))
        ->and(array_map(
            resolve(ScheduledTaskMonitor::class)->status(...),
            [$failedTask, $lateTask, $monitoredScheduledTask, $neverRanTask, $runningTask],
        ))->toBe(['failed', 'late', 'finished', 'never_ran', 'running']);

    $testable->__call('sortTable', ['name']);

    expect(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTask::class))->toBe(array_map(
        FilamentTableRecords::recordKey(...),
        [$monitoredScheduledTask, $failedTask, $neverRanTask, $lateTask, $runningTask],
    ));
});

it('shows a late task in amber and filters the tasks by status', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $now = CarbonImmutable::now();
    $monitoredScheduledTask = monitoredScheduledTask('activity-log:purge', $now->subDays(2), $now->subDays(2), registeredAt: $now->subWeek());
    $finishedTask = monitoredScheduledTask('backup:monitor', $now->subHours(9), $now->subHours(9), registeredAt: $now->subWeek());

    $testable = Livewire::test(ScheduledTasks::class)->assertSeeText('Late');

    expect(statusColumnOf($testable, $monitoredScheduledTask)->getColor(ScheduledTaskMonitor::STATUS_LATE))->toBe('warning');

    $testable->__call('filterTable', ['status', ScheduledTaskMonitor::STATUS_LATE]);

    expect(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTask::class))
        ->toBe([FilamentTableRecords::recordKey($monitoredScheduledTask)])
        ->not->toContain(FilamentTableRecords::recordKey($finishedTask));
});

it('opens with the table filtered by the status in the link of the summary', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00'));
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $now = CarbonImmutable::now();
    $monitoredScheduledTask = monitoredScheduledTask('activity-log:purge', registeredAt: $now->subWeek());
    monitoredScheduledTask('model:prune', $now->setTime(3, 0), $now->setTime(3, 0, 5));
    parse_str((string) parse_url(ScheduledTasks::filteredTableUrl(ScheduledTaskMonitor::STATUS_LATE), PHP_URL_QUERY), $query);

    $testable = Livewire::withQueryParams($query)->test(ScheduledTasks::class);

    expect(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTask::class))->toBe([FilamentTableRecords::recordKey($monitoredScheduledTask)]);
});

it('shows the duration of the last finished run and never for a task without runs', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $now = CarbonImmutable::now();
    $monitoredScheduledTask = monitoredScheduledTask('activity-log:purge', $now->subHours(9), $now->subHours(9));
    $neverRanTask = monitoredScheduledTask('horizon:snapshot');
    scheduledTaskRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, $now->subDay(), ['runtime' => 95.2]);
    scheduledTaskRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, $now->subHours(9), ['runtime' => 2.34]);

    $testable = Livewire::test(ScheduledTasks::class)->assertDontSeeText('0 s');

    $testable->__call('assertTableColumnHasDescription', ['last_started_at', '2.3 s', $monitoredScheduledTask]);
    $testable->__call('assertTableColumnStateSet', ['last_started_at', null, $neverRanTask]);

    expect(ScheduledTasksTable::duration(95.2))->toBe('1 min 35 s');
});

it('does not show the duration of an older run next to a run that failed or is still going', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $now = CarbonImmutable::now();
    $failedTask = monitoredScheduledTask('backup:monitor', $now->subHour(), $now->subDay(), $now->subMinutes(59));
    $runningTask = monitoredScheduledTask('trusted-devices:purge', $now->subMinute(), $now->subDay());

    foreach ([$failedTask, $runningTask] as $monitoredScheduledTask) {
        scheduledTaskRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, $now->subDay(), ['runtime' => 2.34]);
    }

    Livewire::test(ScheduledTasks::class)->assertDontSeeText('2.3 s');
});

it('shows the last failure message on a failed task and a generic icon for an unknown task', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $now = CarbonImmutable::now();
    $monitoredScheduledTask = monitoredScheduledTask('backup:monitor', $now->subHours(9), $now->subDays(2), $now->subHours(9));
    scheduledTaskRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, $now->subDays(3), ['failure_message' => 'An older failure']);
    scheduledTaskRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, $now->subHours(9), ['failure_message' => 'The backup disk is not reachable']);

    $textColumn = statusColumnOf(Livewire::test(ScheduledTasks::class), $monitoredScheduledTask);

    expect($textColumn->getTooltip(ScheduledTaskMonitor::STATUS_FAILED))->toBe('The backup disk is not reachable')
        ->and($textColumn->getTooltip(ScheduledTaskMonitor::STATUS_FINISHED))->toBeNull()
        ->and(ScheduledTasksTable::taskIcon(new MonitoredScheduledTask(['name' => 'reports:send'])))->toBe(Heroicon::OutlinedClock)
        ->and(ScheduledTasksTable::taskIcon(new MonitoredScheduledTask(['name' => 'database-backup'])))->toBe(Heroicon::OutlinedCircleStack);
});

it('shows when each task runs next', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $monitoredScheduledTask = monitoredScheduledTask('activity-log:purge');

    Livewire::test(ScheduledTasks::class)
        ->__call('assertTableColumnStateSet', ['next_run_at', '2026-12-11T03:00:00+00:00', $monitoredScheduledTask])
        ->__call('assertTableColumnHasDescription', ['next_run_at', 'Daily at 03:00', $monitoredScheduledTask])
        ->assertDontSeeHtml('0 3 * * *');
});

it('filters the tasks by type, frequency and last run', function (string $filter, string $value, array $expectedNames): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $now = CarbonImmutable::now();
    monitoredScheduledTask('database-backup', $now->subHours(5))->forceFill(['type' => 'job'])->save();
    monitoredScheduledTask('horizon:snapshot', $now->subDays(3))->forceFill(['cron_expression' => '*/5 * * * *'])->save();
    monitoredScheduledTask('reports:weekly', $now->subDays(10))->forceFill(['cron_expression' => '0 8 * * 1'])->save();
    monitoredScheduledTask('activity-log:purge');

    $testable = Livewire::test(ScheduledTasks::class);
    $testable->__call('filterTable', [$filter, $value]);

    $shownNames = MonitoredScheduledTask::query()
        ->whereKey(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTask::class))
        ->orderBy('name')
        ->pluck('name')
        ->all();

    expect($shownNames)->toBe($expectedNames);
})->with([
    'type' => ['type', 'job', ['database-backup']],
    'several times a day' => ['frequency', 'several_times_a_day', ['horizon:snapshot']],
    'once a day' => ['frequency', 'daily', ['activity-log:purge', 'database-backup']],
    'not every day' => ['frequency', 'less_than_daily', ['reports:weekly']],
    'ran in the last 24 hours' => ['last_run', 'last_24_hours', ['database-backup']],
    'ran in the last 7 days' => ['last_run', 'last_7_days', ['database-backup', 'horizon:snapshot']],
    'ran longer ago' => ['last_run', 'older', ['reports:weekly']],
    'never ran' => ['last_run', 'never', ['activity-log:purge']],
    'an unknown frequency in the address' => ['frequency', 'unknown', ['activity-log:purge', 'database-backup', 'horizon:snapshot', 'reports:weekly']],
]);

it('offers only the types in use and says when no task matches the filters', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    monitoredScheduledTask('activity-log:purge');

    $testable = Livewire::test(ScheduledTasks::class);
    $typeFilter = FilamentTableRecords::table($testable)->getTable()->getFilter('type');

    throw_unless($typeFilter instanceof SelectFilter, LogicException::class, 'The scheduled tasks table must have a type filter.');

    expect($typeFilter->getOptions())->toBe(['command' => 'Command']);

    $testable->__call('filterTable', ['last_run', 'last_24_hours']);
    $testable->assertSeeText('No task matches')->assertDontSeeText('No monitored scheduled tasks');
});

it('says under the status why a task failed or is late, and nothing for a healthy one', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale('es');
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00'));

    $now = CarbonImmutable::now();
    $failedTask = monitoredScheduledTask('backup:monitor', $now->setTime(3, 0), null, $now->setTime(3, 0, 5));
    $silentTask = monitoredScheduledTask('reports:send', $now->setTime(3, 0), null, $now->setTime(3, 0, 5));
    $lateToday = monitoredScheduledTask('activity-log:purge', $now->subDay()->setTime(3, 0), $now->subDay()->setTime(3, 0, 5), registeredAt: $now->subWeek());
    $lateForDays = monitoredScheduledTask('database-backup', $now->subDays(3)->setTime(3, 0), $now->subDays(3)->setTime(3, 0, 5), registeredAt: $now->subWeek());
    $healthyTask = monitoredScheduledTask('model:prune', $now->setTime(3, 0), $now->setTime(3, 0, 5));
    $error = 'The backup disk is not reachable '.str_repeat('x', 100);
    scheduledTaskRunLog($failedTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, $now->setTime(3, 0, 5), ['failure_message' => $error]);

    $testable = Livewire::test(ScheduledTasks::class);
    $reasonOf = static fn (MonitoredScheduledTask $monitoredScheduledTask): mixed => statusColumnOf($testable, $monitoredScheduledTask)->getDescriptionBelow();

    expect($reasonOf($failedTask))->toBe(mb_substr($error, 0, 80).'...')
        ->and($reasonOf($silentTask))->toBe('La ejecución no dejó un mensaje de error.')
        ->and($reasonOf($lateToday))->toBe('Debía ejecutarse a las 03:00')
        ->and($reasonOf($lateForDays))->toBe('Debía ejecutarse el 8 dic. 2026, 03:00')
        ->and($reasonOf($healthyTask))->toBeNull();
});

it('reads the errors of the failed tasks with the same number of queries whatever their number', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $now = CarbonImmutable::now();
    $addFailedTask = function (string $name) use ($now): void {
        $monitoredScheduledTask = monitoredScheduledTask($name, $now->subMinutes(2), null, $now->subMinute());
        scheduledTaskRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, $now->subMinute(), ['failure_message' => $name.' broke']);
    };
    $logQueryCount = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(ScheduledTasks::class)->assertSeeText('broke');
        DB::disableQueryLog();

        return \count(array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains($query['query'], 'monitored_scheduled_task_log_items')));
    };

    $addFailedTask('task:first');
    $singleTaskQueryCount = $logQueryCount();

    foreach (range(1, 5) as $taskNumber) {
        $addFailedTask('task:'.$taskNumber);
    }

    expect($logQueryCount())->toBe($singleTaskQueryCount);
});

it('leaves the stored name out of the row but still finds the task by it', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $monitoredScheduledTask = monitoredScheduledTask('activity-log:purge');
    monitoredScheduledTask('backup:monitor');

    $testable = Livewire::test(ScheduledTasks::class)->assertDontSeeText('activity-log:purge');
    $testable->__call('searchTable', ['activity-log']);

    expect(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTask::class))->toBe([FilamentTableRecords::recordKey($monitoredScheduledTask)]);
});

it('explains how to register the tasks when none is monitored', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(ScheduledTasks::class)
        ->assertSeeText('No monitored scheduled tasks')
        ->assertSeeText('schedule-monitor:sync');
});

it('names the tasks and their schedule in the panel language and hides their type by default', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale('es');

    MonitoredScheduledTask::query()->create([
        'name' => 'database-backup',
        'type' => 'job',
        'cron_expression' => '0 1 * * *',
        'grace_time_in_minutes' => 5,
    ]);

    $testable = Livewire::test(ScheduledTasks::class)->assertSeeText(['Respaldo de la base de datos', 'Diario a las 01:00']);
    $isTypeShown = static fn (): bool => \array_key_exists('type', FilamentTableRecords::table($testable)->getTable()->getVisibleColumns());

    expect($isTypeShown())->toBeFalse();

    $testable->__call('toggleAllTableColumns', []);

    expect($isTypeShown())->toBeTrue();
});

it('translates the task names from the command or job and keeps unknown ones', function (string $name, string $type, string $expectedLabel): void {
    $monitoredScheduledTask = new MonitoredScheduledTask(['name' => $name, 'type' => $type]);

    expect(ScheduledTasksTable::taskLabel($monitoredScheduledTask))->toBe($expectedLabel);
})->with([
    'command' => ['activity-log:purge', 'command', 'Activity log cleanup'],
    'command with arguments' => ['activity-log:purge --days=30', 'command', 'Activity log cleanup'],
    'job with a monitor name' => ['database-backup', 'job', 'Database backup'],
    'prune with a monitor name' => ['monitoring-history-prune', 'command', 'Monitoring history cleanup'],
    'failed jobs prune' => ['failed-jobs-prune', 'command', 'Failed jobs cleanup'],
    'unknown command' => ['reports:send', 'command', 'reports:send'],
]);

it('describes the usual schedules in words and keeps any other cron expression', function (string $cronExpression, string $expectedSchedule): void {
    expect(ScheduledTasksTable::schedule($cronExpression))->toBe($expectedSchedule);
})->with([
    'every minute' => ['* * * * *', 'Every minute'],
    'every five minutes' => ['*/5 * * * *', 'Every 5 minutes'],
    'hourly' => ['15 * * * *', 'Every hour at minute 15'],
    'daily' => ['30 3 * * *', 'Daily at 03:30'],
    'weekly' => ['0 4 * * 1', 'Mondays at 04:00'],
    'weekly on a Sunday written as 7' => ['0 4 * * 7', 'Sundays at 04:00'],
    'several days a week' => ['0 4 * * 1-5', '0 4 * * 1-5'],
    'every hour of a day' => ['0 * * * 1', '0 * * * 1'],
    'monthly' => ['0 4 1 * *', '0 4 1 * *'],
]);

it('registers the backup and the history prune under fixed names', function (): void {
    Artisan::call('schedule-monitor:sync');

    expect(MonitoredScheduledTask::query()->pluck('name')->all())
        ->toContain('database-backup', 'monitoring-history-prune', 'failed-jobs-prune')
        ->not->toContain(RunDatabaseBackup::class);
});

it('lets a monitoring operator run the safe tasks now and tells when they succeeded', function (string $name, string $expectedLabel): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $monitoredScheduledTask = monitoredScheduledTask($name);
    Artisan::shouldReceive('call')->once()->with($name, [], Mockery::type(BufferedOutput::class))->andReturn(0);

    $testable = Livewire::test(ScheduledTasks::class);
    $testable->__call('assertActionVisible', [TestAction::make('runNow')->table($monitoredScheduledTask)]);
    $testable->__call('callAction', [TestAction::make('runNow')->table($monitoredScheduledTask)]);

    Notification::assertNotified("{$expectedLabel} ran successfully.");
})->with([
    'horizon snapshot' => ['horizon:snapshot', 'Horizon metrics snapshot'],
    'backup monitor' => ['backup:monitor', 'Backup health check'],
]);

it('tells in plain words when a task run now could not finish, without its exit code', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $monitoredScheduledTask = monitoredScheduledTask('horizon:snapshot');
    Artisan::shouldReceive('call')->once()->with('horizon:snapshot', [], Mockery::type(BufferedOutput::class))->andReturn(1);

    Livewire::test(ScheduledTasks::class)
        ->__call('callAction', [TestAction::make('runNow')->table($monitoredScheduledTask)]);

    Notification::assertNotified(
        Notification::make()
            ->title('Horizon metrics snapshot could not finish.')
            ->body('Open its history to see what went wrong.')
            ->danger(),
    );
});

it('hides run now from a monitoring reader and on the tasks that change data', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $monitoredScheduledTask = monitoredScheduledTask('horizon:snapshot');

    Livewire::test(ScheduledTasks::class)
        ->__call('assertActionHidden', [TestAction::make('runNow')->table($monitoredScheduledTask)]);

    $tasksThatChangeData = array_map(
        monitoredScheduledTask(...),
        ['activity-log:purge', 'database-backup', 'monitoring-history-prune', 'trusted-devices:purge'],
    );

    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $testable = Livewire::test(ScheduledTasks::class);
    $testable->__call('assertActionVisible', [TestAction::make('runNow')->table($monitoredScheduledTask)]);

    foreach ($tasksThatChangeData as $taskThatChangeData) {
        $testable->__call('assertActionHidden', [TestAction::make('runNow')->table($taskThatChangeData)]);
    }
});

it('opens the detail page of each task from its row to a monitoring reader', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $monitoredScheduledTask = monitoredScheduledTask('activity-log:purge');
    $otherTask = monitoredScheduledTask('horizon:snapshot');

    $testable = Livewire::test(ScheduledTasks::class);
    $table = FilamentTableRecords::table($testable)->getTable();

    expect($table->getRecordUrl($monitoredScheduledTask))->toBe(ViewScheduledTask::getUrl(['task' => $monitoredScheduledTask->id]))
        ->and($table->getRecordUrl($otherTask))->toEndWith("/admin/scheduled-tasks/{$otherTask->id}");

    $testable->assertSeeHtml('href="'.e(ViewScheduledTask::getUrl(['task' => $monitoredScheduledTask->id])).'"')
        ->__call('assertActionVisible', [TestAction::make('history')->table($monitoredScheduledTask)]);
});
