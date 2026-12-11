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
 * The cards of the overview, keyed by card.
 *
 * @return array<string, array{key: string, label: string, icon: Heroicon, value: string, caption: string, url: string|null, trend: list<float>|null, trendPoints: string|null, footer: array{text: string, tone: 'success'|'danger'|'warning'|'gray', icon: Heroicon|null}, actionLabel: string|null}>
 */
function overviewCards(): array
{
    $cards = [];

    foreach ((new ScheduledTasksOverview)->getIndicators() as $indicator) {
        $cards[$indicator['key']] = $indicator;
    }

    return $cards;
}

it('shows the five cards with the summary of the scheduled tasks in the panel language', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale('es');

    $now = CarbonImmutable::now();
    $monitoredScheduledTask = overviewTask('activity-log:purge', $now->setTime(3, 0));
    $backupMonitor = overviewTask('backup:monitor', $now->setTime(3, 0));
    overviewTask('horizon:snapshot', $now->setTime(11, 55), '*/5 * * * *');
    overviewRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, $now->setTime(3, 0, 5));
    overviewRunLog($backupMonitor, MonitoredScheduledTaskLogItem::TYPE_FAILED, $now->setTime(3, 0, 5));

    $cards = overviewCards();

    expect(array_keys($cards))->toBe(['monitored', 'runs', 'failures', 'late', 'next'])
        ->and($cards['monitored']['value'])->toBe('3')
        ->and($cards['runs']['value'])->toBe('2')
        ->and($cards['runs']['trendPoints'])->toBeString()
        ->and($cards['failures']['value'])->toBe('1')
        ->and($cards['late']['value'])->toBe('0')
        ->and($cards['next']['caption'])->toBe('Métricas de Horizon');

    Livewire::test(ScheduledTasksOverview::class)
        ->assertSeeText(['Tareas monitoreadas', 'Ejecuciones', 'Fallos', 'Atrasadas', 'Próxima tarea', '1 tarea falló', 'Todas a tiempo']);
});

it('keeps failures and late tasks neutral at zero and colors them when there is one', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $now = CarbonImmutable::now();
    $monitoredScheduledTask = overviewTask('activity-log:purge', $now->setTime(3, 0));

    $calmCards = overviewCards();

    overviewTask('backup:monitor');
    overviewRunLog($monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, $now->setTime(3, 0, 5));

    $alertCards = overviewCards();

    expect($calmCards['failures']['footer']['tone'])->toBe('gray')
        ->and($calmCards['late']['footer']['tone'])->toBe('gray')
        ->and($alertCards['failures']['footer']['tone'])->toBe('danger')
        ->and($alertCards['late']['footer']['tone'])->toBe('warning')
        ->and($alertCards['late']['value'])->toBe('1');
});

it('shows zeros and no next task when no task is monitored', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    $cards = overviewCards();

    expect($cards['monitored']['value'])->toBe('0')
        ->and($cards['next']['value'])->toBe('—')
        ->and($cards['next']['caption'])->toBe('No upcoming task');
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
