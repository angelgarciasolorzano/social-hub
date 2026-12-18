<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTasksOverview;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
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
 * @return array<string, array{key: string, text: string, icon: Heroicon, tone: 'danger'|'gray', trendPoints: string|null}>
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
    ])->and(array_column($summary['facts'], 'key'))->toBe(['next_task', 'runs', 'failures']);

    Livewire::test(ScheduledTasksOverview::class)->assertSeeText([
        '4 tareas monitoreadas',
        'Fallidas',
        'Atrasada',
        'Terminadas',
        'Próxima: Métricas de Horizon, en 5 minutos (10 dic. 2026, 12:05)',
        '2 ejecuciones en las últimas 24 horas',
        '2 fallos en los últimos 7 días (2 tareas)',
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

it('shows a message and no next task when no task is monitored', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    expect(overviewFacts())
        ->toBeEmpty();

    Livewire::test(ScheduledTasksOverview::class)
        ->assertSeeText(['No monitored tasks', 'There is nothing to summarize yet.'])
        ->assertDontSeeText('Next:');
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
