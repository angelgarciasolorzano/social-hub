<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTasksOverview;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00'));
});

/**
 * A monitored task due daily at 03:00, registered a week ago, with the given last start and finish.
 */
function overviewTask(string $name, ?CarbonImmutable $lastStartedAt = null, string $cronExpression = '0 3 * * *'): MonitoredScheduledTask
{
    return MonitoredScheduledTask::query()->create([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => $cronExpression,
        'grace_time_in_minutes' => 5,
        'last_started_at' => $lastStartedAt,
        'last_finished_at' => $lastStartedAt?->addSeconds(5),
        'created_at' => CarbonImmutable::now()->subWeek(),
    ]);
}

function overviewRunLog(MonitoredScheduledTask $monitoredScheduledTask, string $type, CarbonImmutable $createdAt): void
{
    MonitoredScheduledTaskLogItem::query()->create([
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => $type,
        'meta' => [],
        'created_at' => $createdAt,
    ]);
}

/**
 * The facts under the statuses, keyed by fact.
 *
 * @return array<string, array{key: string, label: string, value: string, tone: 'danger'|'gray', task: array{label: string, url: string}|null, note: string|null, trendPoints: string|null}>
 */
function overviewFacts(): array
{
    return array_column((new ScheduledTasksOverview)->getSummary()['facts'], null, 'key');
}

it('shows the number of tasks in each status and the facts in the panel language', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale('es');

    $now = CarbonImmutable::now();
    $monitoredScheduledTask = overviewTask('activity-log:purge', $now->setTime(3, 0));
    $backupMonitor = overviewTask('backup:monitor', $now->setTime(3, 0));
    overviewTask('horizon:snapshot', $now->setTime(11, 55), '*/5 * * * *');
    overviewTask('backup:run');
    overviewRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, $now->setTime(3, 0, 5));
    overviewRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, $now->subDay()->setTime(3, 0, 5));
    overviewRunLog($backupMonitor, MonitoredScheduledTaskLogItem::TYPE_FAILED, $now->setTime(3, 0, 5));

    $summary = (new ScheduledTasksOverview)->getSummary();

    expect(array_column($summary['statuses'], 'count', 'key'))->toBe([
        'failed' => 0,
        'late' => 1,
        'running' => 0,
        'skipped' => 0,
        'finished' => 3,
        'never_ran' => 0,
    ])->and(array_column($summary['facts'], 'key'))->toBe(['next_run', 'runs', 'failures']);

    Livewire::test(ScheduledTasksOverview::class)->assertSeeText([
        '4 tareas monitoreadas',
        'Fallidas',
        'Atrasada',
        'Terminadas',
        '1 tarea no se ejecutó a su hora',
        'Ver atrasada',
        'En 5 minutos',
        'Métricas de Horizon',
        '10 dic. 2026, 12:05',
        'Ejecuciones, últimas 24 horas',
        'Último fallo hace 8 horas',
    ]);
});

it('colors the failures and draws the trends only when there is something to show', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $now = CarbonImmutable::now();
    $monitoredScheduledTask = overviewTask('activity-log:purge', $now->setTime(3, 0));

    $calmFacts = overviewFacts();

    overviewRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, $now->setTime(3, 0, 5));

    $alertFacts = overviewFacts();

    expect($calmFacts['failures']['tone'])->toBe('gray')
        ->and($calmFacts['failures']['trendPoints'])->toBeNull()
        ->and($calmFacts['runs']['trendPoints'])->toBeNull()
        ->and($alertFacts['failures']['tone'])->toBe('danger')
        ->and($alertFacts['failures']['trendPoints'])->toBeString()
        ->and($alertFacts['runs']['trendPoints'])->toBeString();
});

it('links each problem to the table with only its tasks', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $now = CarbonImmutable::now();
    overviewTask('backup:run');
    overviewTask('activity-log:purge', $now->setTime(3, 0))->forceFill(['last_finished_at' => null, 'last_failed_at' => $now->setTime(3, 0, 5)])->save();

    $problems = (new ScheduledTasksOverview)->getSummary()['problems'];

    expect(array_column($problems, 'key'))->toBe(['failed', 'late'])
        ->and($problems[0]['link']['url'])->toBe(ScheduledTasks::filteredTableUrl(ScheduledTaskMonitor::STATUS_FAILED))
        ->and($problems[1]['link']['url'])->toBe(ScheduledTasks::filteredTableUrl(ScheduledTaskMonitor::STATUS_LATE));
});

it('says that everything is fine without problems', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    overviewTask('activity-log:purge', CarbonImmutable::now()->setTime(3, 0));

    expect((new ScheduledTasksOverview)->getSummary()['problems'])
        ->toBeEmpty();
    Livewire::test(ScheduledTasksOverview::class)->assertSeeText('No task is failing or late.');
});

it('never rounds the success rate up to 100 % and shows none without runs', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $now = CarbonImmutable::now();
    $monitoredScheduledTask = overviewTask('activity-log:purge', $now->setTime(3, 0));

    expect(overviewFacts()['runs']['note'])->toBe('No runs in 7 days');

    MonitoredScheduledTaskLogItem::query()->insert(array_fill(0, 2_999, [
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => MonitoredScheduledTaskLogItem::TYPE_FINISHED,
        'created_at' => $now->subDay(),
    ]));
    overviewRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, $now->subDay());

    expect(overviewFacts()['runs']['note'])->toBe('99.9% succeeded in 7 days');
});

it('shows a message and no next task when no task is monitored', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    expect(overviewFacts())
        ->toBeEmpty();

    Livewire::test(ScheduledTasksOverview::class)
        ->assertSeeText(['No monitored tasks', 'There is nothing to summarize yet.'])
        ->assertDontSeeText(['Next run', 'No task is failing or late.']);
});

it('is only shown to administrators who can view the monitoring', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin);

    expect(ScheduledTasksOverview::canView())->toBeFalse();

    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    expect(ScheduledTasksOverview::canView())->toBeTrue();
});

it('is not one of the dashboard widgets', function (): void {
    expect(AdminFilamentTestContext::adminPanel()->getWidgets())->not->toContain(ScheduledTasksOverview::class);
});
