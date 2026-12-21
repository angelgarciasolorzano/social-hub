<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskRunsTable;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\App;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;
use Tests\TestCase;

function runsTableTask(string $name = 'horizon:snapshot'): MonitoredScheduledTask
{
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => '*/5 * * * *',
        'grace_time_in_minutes' => 5,
    ])->save();

    return $monitoredScheduledTask;
}

/**
 * Record a log item of the task the given minutes ago.
 *
 * @param  array<string, mixed>  $meta
 */
function runsTableEntry(MonitoredScheduledTask $monitoredScheduledTask, string $type, int $minutesAgo, array $meta = []): MonitoredScheduledTaskLogItem
{
    $monitoredScheduledTaskLogItem = new MonitoredScheduledTaskLogItem;
    $monitoredScheduledTaskLogItem->forceFill([
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => $type,
        'meta' => $meta,
        'created_at' => CarbonImmutable::now()->subMinutes($minutesAgo),
    ])->save();

    return $monitoredScheduledTaskLogItem;
}

/**
 * @return Testable<ScheduledTaskRunsTable>
 */
function runsTable(MonitoredScheduledTask $monitoredScheduledTask): Testable
{
    return Livewire::test(ScheduledTaskRunsTable::class, ['taskId' => $monitoredScheduledTask->id]);
}

/**
 * @param  list<MonitoredScheduledTaskLogItem>  $logItems
 * @return list<string>
 */
function runsTableKeys(array $logItems): array
{
    return array_map(FilamentTableRecords::recordKey(...), $logItems);
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
});

it('lists only the runs of its task, newest first, without the starts of ended runs', function (): void {
    $monitoredScheduledTask = runsTableTask();
    runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_STARTING, 30);
    $monitoredScheduledTaskLogItem = runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 29, ['runtime' => 1.5]);
    $failedRun = runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 20, ['failure_message' => 'Redis is down']);
    $skippedRun = runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_SKIPPED, 10);
    $runningRun = runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_STARTING, 1);
    runsTableEntry(runsTableTask('backup:monitor'), MonitoredScheduledTaskLogItem::TYPE_FAILED, 5, ['failure_message' => 'Another task']);

    $testable = runsTable($monitoredScheduledTask)
        ->assertSeeText(['Run history', 'Running', 'Skipped', 'Failed', 'Finished', '1.5 s', 'Redis is down'])
        ->assertDontSeeText('Another task');

    expect(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTaskLogItem::class))
        ->toBe(runsTableKeys([$runningRun, $skippedRun, $failedRun, $monitoredScheduledTaskLogItem]));
});

it('shows the error under the result only on the runs that have one, as escaped text', function (): void {
    $monitoredScheduledTask = runsTableTask();
    runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 20);

    expect(substr_count(runsTable($monitoredScheduledTask)->html(), 'fi-ta-text-description'))->toBe(1);

    runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 10, [
        'failure_message' => "<script>alert('x')</script>",
    ]);

    $testable = runsTable($monitoredScheduledTask)
        ->assertSeeHtml('&lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;')
        ->assertDontSeeHtml("<script>alert('x')</script>");

    expect(substr_count($testable->html(), 'fi-ta-text-description'))->toBe(3);
});

it('writes the memory with the decimal comma in Spanish', function (): void {
    App::setLocale(PreferredLocale::SPANISH->value);
    $monitoredScheduledTask = runsTableTask();
    runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 20, ['memory' => 1_572_864]);

    runsTable($monitoredScheduledTask)->assertSeeText('1,5 MB')->assertDontSeeText('1.5 MB');
});

it('narrows the runs by result and by origin', function (): void {
    $monitoredScheduledTask = runsTableTask();
    $monitoredScheduledTaskLogItem = runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 30);
    $manualRun = runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 20, ['manual' => true, 'user_id' => 1]);
    $failedRun = runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 10);

    $testable = runsTable($monitoredScheduledTask);
    $testable->__call('filterTable', ['type', MonitoredScheduledTaskLogItem::TYPE_FAILED]);

    expect(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTaskLogItem::class))->toBe(runsTableKeys([$failedRun]));

    $testable->__call('resetTableFilters', []);
    $testable->__call('filterTable', ['origin', 'manual']);

    expect(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTaskLogItem::class))->toBe(runsTableKeys([$manualRun]));

    $testable->__call('filterTable', ['origin', 'scheduled']);

    expect(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTaskLogItem::class))->toBe(runsTableKeys([$failedRun, $monitoredScheduledTaskLogItem]));
});

it('narrows the runs by duration, with each limit in one range only', function (string $range, array $expectedRuntimes): void {
    $monitoredScheduledTask = runsTableTask();

    foreach ([0.4, 1, 9.5, 10, 59.9, 60, 125] as $position => $runtime) {
        runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 60 - $position, ['runtime' => $runtime]);
    }

    runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_SKIPPED, 5);

    $testable = runsTable($monitoredScheduledTask);
    $testable->__call('filterTable', ['duration', $range]);

    $shownRuntimes = MonitoredScheduledTaskLogItem::query()
        ->whereKey(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTaskLogItem::class))
        ->orderBy('id')
        ->get()
        ->map(static fn (MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): mixed => $monitoredScheduledTaskLogItem->meta['runtime'] ?? null)
        ->all();

    expect($shownRuntimes)->toEqual($expectedRuntimes);
})->with([
    'under a second' => ['under_1_second', [0.4]],
    'one to ten seconds' => ['under_10_seconds', [1, 9.5]],
    'ten to sixty seconds' => ['under_1_minute', [10, 59.9]],
    'a minute or more' => ['over_1_minute', [60, 125]],
]);

it('narrows the runs by their output and by day, both days included', function (): void {
    $monitoredScheduledTask = runsTableTask();
    $monitoredScheduledTaskLogItem = runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 3 * 1440, ['output' => 'Snapshot stored.']);
    $emptyOutputRun = runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 1440, ['output' => '']);
    $runWithoutOutput = runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 10);

    $testable = runsTable($monitoredScheduledTask);
    $testable->__call('filterTable', ['output', 'kept']);

    expect(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTaskLogItem::class))->toBe(runsTableKeys([$monitoredScheduledTaskLogItem]));

    $testable->__call('filterTable', ['output', 'empty']);

    expect(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTaskLogItem::class))->toBe(runsTableKeys([$runWithoutOutput, $emptyOutputRun]));

    $testable->__call('resetTableFilters', []);
    $testable->__call('filterTable', ['created_at', ['created_from' => '2026-12-07', 'created_until' => '2026-12-09']]);
    $testable->assertSeeText(['From: Dec 7, 2026', 'Until: Dec 9, 2026']);

    expect(FilamentTableRecords::shownKeys($testable, MonitoredScheduledTaskLogItem::class))->toBe(runsTableKeys([$emptyOutputRun, $monitoredScheduledTaskLogItem]));
});

it('tells an empty history from filters without matches', function (): void {
    $monitoredScheduledTask = runsTableTask();

    runsTable($monitoredScheduledTask)->assertSeeText('This task has not run yet.');

    runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 10);
    $testable = runsTable($monitoredScheduledTask);
    $testable->__call('filterTable', ['type', MonitoredScheduledTaskLogItem::TYPE_FAILED]);

    $testable->assertSeeText('No run matches the filters.')->assertDontSeeText('This task has not run yet.');
});

it('names the administrator who ran a manual run, or says unknown when it cannot', function (): void {
    $monitoredScheduledTask = runsTableTask();
    $user = createUserNamed('Ada Operator');
    $deletedAdministrator = createUserNamed('Gone Operator');
    runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 30, ['manual' => true, 'user_id' => $user->id]);
    runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 20, ['manual' => true, 'user_id' => $deletedAdministrator->id]);
    runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 10, ['manual' => true]);
    runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 5);
    $deletedAdministrator->forceDelete();

    runsTable($monitoredScheduledTask)
        ->assertSeeText(['Run by Ada Operator', 'Run by Unknown', 'Scheduled'])
        ->assertDontSeeText('Gone Operator');
});

it('offers the output only on the runs that kept one and shows it as escaped text', function (): void {
    $monitoredScheduledTask = runsTableTask();
    $monitoredScheduledTaskLogItem = runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 20, [
        'output' => "Snapshot stored.\n<script>alert('x')</script>",
    ]);
    $runWithoutOutput = runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, 10);
    $truncatedRun = runsTableEntry($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, 5, [
        'output' => 'Partial output',
        ScheduledTaskMonitor::OUTPUT_TRUNCATED_META_KEY => true,
    ]);

    $testable = runsTable($monitoredScheduledTask);
    $testable->__call('assertActionHidden', [TestAction::make('output')->table($runWithoutOutput)]);
    $testable->__call('mountAction', [TestAction::make('output')->table($monitoredScheduledTaskLogItem)]);
    $testable->__call('assertMountedActionModalSee', ['Snapshot stored.']);
    $testable->__call('assertMountedActionModalSeeHtml', ['&lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;']);
    $testable->__call('assertMountedActionModalDontSeeHtml', [["<script>alert('x')</script>", 'Output truncated']]);

    $testable = runsTable($monitoredScheduledTask);
    $testable->__call('mountAction', [TestAction::make('output')->table($truncatedRun)]);
    $testable->__call('assertMountedActionModalSee', [['Partial output', 'Output truncated: only the first 10,000 characters were kept.']]);
});

it('keeps its task locked and stays hidden without the monitoring view', function (): void {
    $monitoredScheduledTask = runsTableTask();

    expect(static fn () => runsTable($monitoredScheduledTask)->set('taskId', runsTableTask('backup:monitor')->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin);

    expect(ScheduledTaskRunsTable::canView())->toBeFalse();
});
