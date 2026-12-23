<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Pages\ViewScheduledTask;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskRunsChart;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskRunsTable;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskRuntimeChart;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskStatisticsOverview;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Jobs\GenerateMonitoringReport;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Services\DashboardBackupSummaryCache;
use App\Modules\Admin\Services\MonitoringTargetSettings;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * A monitored task registered a week ago, daily at 03:00 unless the attributes say otherwise.
 *
 * @param  array<model-property<MonitoredScheduledTask>, mixed>  $attributes
 */
function viewScheduledTaskPageTask(array $attributes = []): MonitoredScheduledTask
{
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => 'activity-log:purge',
        'type' => 'command',
        'cron_expression' => '0 3 * * *',
        'grace_time_in_minutes' => 5,
        'created_at' => CarbonImmutable::now()->subWeek(),
        ...$attributes,
    ])->save();

    return $monitoredScheduledTask;
}

function viewScheduledTaskPageUrl(MonitoredScheduledTask|int $task): string
{
    return ViewScheduledTask::getUrl(['task' => $task instanceof MonitoredScheduledTask ? $task->id : $task], isAbsolute: false);
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
    config()->set('backup.backup.name', 'social-hub-test');
    Cache::forget(DashboardBackupSummaryCache::KEY);
    Storage::fake('backups');
});

it('shows the header of the task to a monitoring reader', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $monitoredScheduledTask = viewScheduledTaskPageTask(['last_started_at' => CarbonImmutable::parse('2026-12-10 03:00:00'), 'last_finished_at' => CarbonImmutable::parse('2026-12-10 03:00:05')]);

    $this->get(viewScheduledTaskPageUrl($monitoredScheduledTask))
        ->assertOk()
        ->assertSeeText([
            'Activity log cleanup',
            'Technical details',
            'Registered as',
            'activity-log:purge',
            'Deletes the activity log entries older than the retention period',
            'Finished',
            'Last run: Dec 10, 2026 03:00 (9 hours ago)',
            'Daily at 03:00',
            '0 3 * * *',
            'UTC',
            '5 minutes',
            'After that it counts as late.',
            'Next runs',
        ])
        ->assertSeeTextInOrder(['Friday, Dec 11, 2026 03:00', 'Saturday, Dec 12, 2026 03:00', 'Sunday, Dec 13, 2026 03:00', 'Monday, Dec 14, 2026 03:00', 'Tuesday, Dec 15, 2026 03:00'])
        ->assertSeeHtml(['data-value="activity-log:purge"', 'data-value="0 3 * * *"', 'aria-label="Copy Cron expression"']);
});

it('describes an unknown task with the generic text and its stored name', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $monitoredScheduledTask = viewScheduledTaskPageTask(['name' => 'reports:send', 'cron_expression' => 'not a cron expression', 'grace_time_in_minutes' => 1]);

    $this->get(viewScheduledTaskPageUrl($monitoredScheduledTask))
        ->assertOk()
        ->assertSeeText(['reports:send', 'A task of the application scheduler.', '1 minute', 'No upcoming runs: its schedule is not valid.', 'Not scheduled', 'It has not run yet.', 'There are no runs to show yet.']);
});

it('forbids the page without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(viewScheduledTaskPageUrl(viewScheduledTaskPageTask()))->assertForbidden();
});

it('responds with not found for a task that does not exist', function (string|int $task): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get('/admin/scheduled-tasks/'.$task)->assertNotFound();
})->with([
    'unknown id' => [999_999],
    'not an id' => ['abc'],
]);

it('lives at the task path and stays out of the navigation', function (): void {
    expect(ViewScheduledTask::getUrl(['task' => 42], isAbsolute: false))->toBe('/admin/scheduled-tasks/42')
        ->and(ViewScheduledTask::shouldRegisterNavigation())->toBeFalse();
});

it('shows the cards, the charts and the history of its own task only', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $monitoredScheduledTask = viewScheduledTaskPageTask();
    $otherTask = viewScheduledTaskPageTask(['name' => 'horizon:snapshot']);

    foreach ([[$monitoredScheduledTask, 'Disk full'], [$otherTask, 'Redis is down']] as [$task, $failureMessage]) {
        $monitoredScheduledTaskLogItem = new MonitoredScheduledTaskLogItem;
        $monitoredScheduledTaskLogItem->forceFill([
            'monitored_scheduled_task_id' => $task->id,
            'type' => MonitoredScheduledTaskLogItem::TYPE_FAILED,
            'meta' => ['failure_message' => $failureMessage],
            'created_at' => CarbonImmutable::now()->subHour(),
        ])->save();
    }

    $this->get(viewScheduledTaskPageUrl($monitoredScheduledTask))
        ->assertOk()
        ->assertSeeTextInOrder(['Activity log cleanup', 'Indicators', 'Run duration', 'Runs per day', 'Run history'])
        ->assertSeeText('Disk full')
        ->assertDontSeeText('Redis is down');
});

it('offers run now to a monitoring operator on the safe tasks only', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $monitoredScheduledTask = viewScheduledTaskPageTask(['name' => 'horizon:snapshot']);
    Artisan::shouldReceive('call')->once()->with('horizon:snapshot', [], Mockery::type(BufferedOutput::class))->andReturn(0);

    Livewire::test(ViewScheduledTask::class, ['task' => (string) $monitoredScheduledTask->id])
        ->__call('callAction', [TestAction::make('runNow')])
        ->__call('assertNotified', ['Horizon metrics snapshot ran successfully.']);

    Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask(['name' => 'trusted-devices:purge'])->id])
        ->__call('assertActionHidden', [TestAction::make('runNow')]);
});

it('hides run now from a monitoring reader', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask(['name' => 'horizon:snapshot'])->id])
        ->__call('assertActionHidden', [TestAction::make('runNow')]);
});

it('links the backup tasks to Backups with the date of the last backup', function (string $name): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminBackupsReader);
    storeBackupArchive((new RunDatabaseBackup)->filename, 'backup', CarbonImmutable::parse('2026-12-10 03:00:00', 'UTC'));

    Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask(['name' => $name])->id])
        ->assertSeeText(['Last backup: Dec 10, 2026 03:00', 'Open backups']);
})->with(['database-backup', 'backup:monitor']);

it('leaves out the backups link on other tasks and without the backups view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminBackupsReader);

    Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask(['name' => 'horizon:snapshot'])->id])
        ->assertDontSeeText('Open backups');

    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask(['name' => 'backup:monitor'])->id])
        ->assertDontSeeText('Open backups');
});

it('says the last backup is unavailable when the backup storage cannot be read', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminBackupsReader);
    config()->set('backup.backup.destination.disks', []);

    Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask(['name' => 'database-backup'])->id])
        ->assertOk()
        ->assertSeeText(['Backups', 'Unavailable', 'Open backups']);
});

it('points to the health check only while the task is late or failed', function (array $attributes, bool $isFlagged): void {
    /** @var array<string, mixed> $attributes */
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $testable = Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask($attributes)->id]);

    $isFlagged
        ? $testable->assertSeeText('Open its health check')
            ->assertSeeHtml('href="'.url('/admin/health/ScheduledTasks').'"')
        : $testable->assertDontSeeText('Open its health check')->assertDontSeeHtml('aria-label="Active problem"');
})->with([
    'late' => [[], true],
    'failed' => [['last_started_at' => CarbonImmutable::parse('2026-12-10 03:00:00'), 'last_failed_at' => CarbonImmutable::parse('2026-12-10 03:00:05')], true],
    'never ran' => [['created_at' => CarbonImmutable::parse('2026-12-10 11:00:00')], false],
    'finished' => [['last_started_at' => CarbonImmutable::parse('2026-12-10 03:00:00'), 'last_finished_at' => CarbonImmutable::parse('2026-12-10 03:00:05')], false],
]);

it('tells since when the task fails, its last error and its incident, without repeating them', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $monitoredScheduledTask = viewScheduledTaskPageTask([
        'last_started_at' => CarbonImmutable::parse('2026-12-10 03:00:00'),
        'last_failed_at' => CarbonImmutable::parse('2026-12-10 03:00:05'),
    ]);

    foreach ([['finished', '2026-12-08', null], ['failed', '2026-12-09', 'An older error'], ['failed', '2026-12-10', 'Disk is <b>full</b>']] as [$type, $day, $message]) {
        MonitoredScheduledTaskLogItem::query()->create([
            'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
            'type' => $type,
            'meta' => ['failure_message' => $message],
            'created_at' => CarbonImmutable::parse($day.' 03:00:05'),
        ]);
    }

    $monitoringIncident = MonitoringFactories::incident()
        ->forTarget(MonitoringTargetType::ScheduledTask, 'activity-log:purge')
        ->createOne();

    $testable = Livewire::test(ViewScheduledTask::class, ['task' => (string) $monitoredScheduledTask->id])
        ->assertSeeText(['The last run failed', 'Since Dec 9, 2026 03:00 (1 day ago)', 'Open incident'])
        ->assertSeeHtml('Disk is &lt;b&gt;full&lt;/b&gt;')
        ->assertDontSeeText('There is an active incident.');

    expect(substr_count($testable->html(), MonitoringIncidentResource::getUrl('view', ['record' => $monitoringIncident])))->toBe(1);
});

it('marks in the strip the runs that failed and the ones that did not happen', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $monitoredScheduledTask = viewScheduledTaskPageTask(['last_started_at' => CarbonImmutable::parse('2026-12-10 03:00:00'), 'last_finished_at' => CarbonImmutable::parse('2026-12-10 03:00:05')]);

    foreach (['2026-12-08' => 'failed', '2026-12-10' => 'finished'] as $day => $result) {
        foreach (['starting', $result] as $type) {
            MonitoredScheduledTaskLogItem::query()->create([
                'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
                'type' => $type,
                'meta' => [],
                'created_at' => CarbonImmutable::parse($day.' 03:00:01'),
            ]);
        }
    }

    Livewire::test(ViewScheduledTask::class, ['task' => (string) $monitoredScheduledTask->id])
        ->assertSeeText([
            'The last 7 times it was due, the newest last.',
            '1 of 7',
            'Dec 8, 2026 03:00: Failed',
            'Dec 9, 2026 03:00: Did not run',
            'Dec 10, 2026 03:00: Finished Started at 03:00:01.',
            'The scheduler did not start it within the 5 minutes of grace time.',
        ])
        ->assertDontSeeText(['No data', 'The last one']);
});

it('warns about the runs in a row that failed or did not happen, up to the latest with a result', function (array $results, string $count, string $warning): void {
    /** @var array<string, string> $results */
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $monitoredScheduledTask = viewScheduledTaskPageTask(['created_at' => CarbonImmutable::parse('2026-12-07 12:00:00')]);

    foreach ($results as $day => $result) {
        foreach (['starting', $result] as $type) {
            MonitoredScheduledTaskLogItem::query()->create([
                'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
                'type' => $type,
                'meta' => [],
                'created_at' => CarbonImmutable::parse($day.' 03:00:01'),
            ]);
        }
    }

    Livewire::test(ViewScheduledTask::class, ['task' => (string) $monitoredScheduledTask->id])
        ->assertSeeText([$count, $warning]);
})->with([
    'one failed' => [['2026-12-08' => 'finished', '2026-12-09' => 'finished', '2026-12-10' => 'failed'], '2 of 3', 'The last one failed'],
    'two missed after a failure' => [['2026-12-08' => 'failed'], '0 of 3', 'The last 2 did not run'],
]);

it('leaves the run in progress out of the summary and keeps a gap in the history', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $monitoredScheduledTask = viewScheduledTaskPageTask(['created_at' => CarbonImmutable::parse('2026-12-07 12:00:00')]);

    foreach ([['2026-12-08', 'starting'], ['2026-12-08', 'finished'], ['2026-12-09', 'starting'], ['2026-12-10', 'starting']] as [$day, $type]) {
        MonitoredScheduledTaskLogItem::query()->create([
            'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
            'type' => $type,
            'meta' => [],
            'created_at' => CarbonImmutable::parse($day.' 03:00:01'),
        ]);
    }

    Livewire::test(ViewScheduledTask::class, ['task' => (string) $monitoredScheduledTask->id])
        ->assertSeeText(['1 of 1', 'Dec 9, 2026 03:00: No data', 'Dec 10, 2026 03:00: Running']);
});

it('shows an empty strip for a task that was just registered', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask(['created_at' => CarbonImmutable::now()])->id])
        ->assertSeeText('There are no runs to show yet.')
        ->assertDontSeeText('No data');
});

it('passes the chosen period to the indicators and both charts, or 7 days for any other period', function (int $chosenDays, int $expectedDays): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $testable = Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask()->id])
        ->set('days', $chosenDays)
        ->assertSet('days', $expectedDays)
        ->assertSeeText(['Last 7 days', 'Last 30 days']);

    /** @var list<WidgetConfiguration> $widgets */
    $widgets = new ReflectionMethod(ViewScheduledTask::class, 'getFooterWidgets')->invoke($testable->instance());
    $daysByWidget = collect($widgets)->mapWithKeys(
        static fn (WidgetConfiguration $widgetConfiguration): array => [$widgetConfiguration->widget => $widgetConfiguration->getProperties()['days'] ?? null],
    );

    expect($daysByWidget->all())->toBe([
        ScheduledTaskStatisticsOverview::class => $expectedDays,
        ScheduledTaskRuntimeChart::class => $expectedDays,
        ScheduledTaskRunsChart::class => $expectedDays,
        ScheduledTaskRunsTable::class => null,
    ]);
})->with([
    '7 days' => [7, 7],
    '30 days' => [30, 30],
    'any other' => [365, 7],
]);

it('tells when a late task was due', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask()->id])
        ->assertSeeText(['It did not run on time', 'It was due on Dec 10, 2026 03:00 (9 hours ago)']);
});

it('says a job keeps no output', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask(['name' => 'database-backup', 'type' => 'job'])->id])
        ->assertSeeText('This task does not keep its output.');

    Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask()->id])
        ->assertDontSeeText('This task does not keep its output.');
});

it('silences one task and changes its severity, still showing it is late, without touching the others', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $monitoredScheduledTask = viewScheduledTaskPageTask(['name' => 'database-backup', 'type' => 'job']);
    $otherTask = viewScheduledTaskPageTask(['name' => 'backup:monitor']);

    $testable = Livewire::test(ViewScheduledTask::class, ['task' => (string) $monitoredScheduledTask->id])
        ->assertSeeText(['Critical', 'Default']);
    $testable->__call('callAction', ['silenceNotices', ['until' => '2026-12-11 12:00:00', 'reason' => 'Storage migration']]);
    $testable->__call('callAction', ['changeSeverity', ['severity' => 'warning']]);

    $testable
        ->assertSeeText(['Late', 'Notices silenced until Dec 11, 2026 12:00 UTC', 'Storage migration', 'Warning'])
        ->assertDontSeeText('Critical');

    Livewire::test(ViewScheduledTask::class, ['task' => (string) $otherTask->id])
        ->assertDontSeeText('Notices silenced until')
        ->__call('assertActionVisible', ['silenceNotices']);

    expect(resolve(MonitoringTargetSettings::class)->isSilenced(MonitoringTargetType::ScheduledTask, 'database-backup'))->toBeTrue()
        ->and(resolve(MonitoringTargetSettings::class)->isSilenced(MonitoringTargetType::ScheduledTask, 'backup:monitor'))->toBeFalse();
});

it('shows the active incident and the silence of the task together', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $monitoredScheduledTask = viewScheduledTaskPageTask([
        'last_started_at' => CarbonImmutable::parse('2026-12-10 03:00:00'),
        'last_finished_at' => CarbonImmutable::parse('2026-12-10 03:00:05'),
    ]);
    MonitoringFactories::target()
        ->forTarget(MonitoringTargetType::ScheduledTask, 'activity-log:purge')
        ->silenced()
        ->createOne(['silenced_by_user_id' => null]);
    $monitoringIncident = MonitoringFactories::incident()
        ->forTarget(MonitoringTargetType::ScheduledTask, 'activity-log:purge')
        ->createOne();

    Livewire::test(ViewScheduledTask::class, ['task' => (string) $monitoredScheduledTask->id])
        ->assertSeeText(['There is an active incident.', 'Notices silenced until', 'Reason: Planned maintenance', 'Silenced by a deleted account'])
        ->assertSeeHtml(MonitoringIncidentResource::getUrl('view', ['record' => $monitoringIncident]));
});

it('shows a reader the silence of the task without actions', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    MonitoringFactories::target()->forTarget(MonitoringTargetType::ScheduledTask, 'activity-log:purge')->silenced()->createOne();

    $testable = Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask()->id])
        ->assertSeeText(['Notices silenced until', 'Planned maintenance']);

    foreach (['silenceNotices', 'unsilenceNotices', 'changeSeverity'] as $action) {
        $testable->__call('assertActionHidden', [$action]);
    }
});

it('exports the report of its task by its stored name', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    Queue::fake();

    $testable = Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask()->id]);
    $testable->__call('mountAction', ['requestReport']);
    $testable
        ->set('mountedActions.0.data.period_days', 7)
        ->call('callMountedAction')
        ->assertSet('mountedActions', []);

    expect(MonitoringReport::query()->sole()->toArray())->toMatchArray([
        'type' => 'scheduled_task',
        'target_key' => 'activity-log:purge',
        'period_days' => 7,
    ]);
    Queue::assertPushed(GenerateMonitoringReport::class, 1);
});

it('does not export 90 days of a task, whose history only keeps 30', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    Queue::fake();

    $testable = Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask()->id]);
    $testable->__call('mountAction', ['requestReport']);
    $testable
        ->set('mountedActions.0.data.period_days', 90)
        ->call('callMountedAction')
        ->assertHasErrors('mountedActions.0.data.period_days');

    expect(MonitoringReport::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('keeps run now and the notices menu next to the export', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);

    $testable = Livewire::test(ViewScheduledTask::class, ['task' => (string) viewScheduledTaskPageTask(['name' => 'horizon:snapshot'])->id]);

    foreach (['runNow', 'requestReport', 'silenceNotices', 'changeSeverity'] as $action) {
        $testable->__call('assertActionVisible', [$action]);
    }
});
