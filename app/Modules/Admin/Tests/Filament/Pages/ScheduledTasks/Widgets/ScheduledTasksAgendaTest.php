<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Pages\ViewScheduledTask;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTasksAgenda;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;
use Livewire\Livewire;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
    App::setLocale('es');
});

/**
 * A monitored task with its log items of today, each type with its time.
 *
 * @param  list<array{string, string}>  $logItems
 */
function agendaTask(string $name, string $cronExpression, array $logItems = []): MonitoredScheduledTask
{
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => $cronExpression,
        'grace_time_in_minutes' => 5,
        'created_at' => now()->subMonth(),
    ])->save();

    foreach ($logItems as [$type, $time]) {
        MonitoredScheduledTaskLogItem::query()->create([
            'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
            'type' => $type,
            'meta' => [],
            'created_at' => CarbonImmutable::parse('2026-12-10 '.$time, 'UTC'),
        ]);
    }

    return $monitoredScheduledTask;
}

it('says in words what ran, what did not run and what comes next', function (): void {
    $monitoredScheduledTask = agendaTask('backup:monitor', '0 3,9,18 * * *', [['starting', '03:00:01'], ['finished', '03:00:05']]);
    agendaTask('activity-log:purge', '30 4 * * *', [['starting', '04:30:01'], ['failed', '04:30:05']]);

    Livewire::test(ScheduledTasksAgenda::class)
        ->assertSeeText([
            'Ahora, 12:00',
            'Revisión de los respaldos, 03:00: Terminada',
            'Revisión de los respaldos, 09:00: No se ejecutó',
            'Revisión de los respaldos, 18:00: Programada',
            'Limpieza del registro de actividad, 04:30: Fallida',
        ])
        ->assertSeeHtml('href="'.ViewScheduledTask::getUrl(['task' => $monitoredScheduledTask->id], panel: 'admin').'"')
        ->assertSeeHtml('wire:poll.60s');
});

it('places the marks and the current time over the 24 hours', function (): void {
    agendaTask('backup:monitor', '0 6,18 * * *');

    $agenda = (new ScheduledTasksAgenda)->getAgenda();

    expect($agenda['now']['position'])->toBe(50.0)
        ->and(array_column($agenda['tasks'][0]['marks'], 'position'))->toBe([25.0, 75.0]);
});

it('shows the time of a mark only where it does not cover another one', function (string $cronExpression, array $expectedSides): void {
    agendaTask('backup:monitor', $cronExpression);

    expect(array_column((new ScheduledTasksAgenda)->getAgenda()['tasks'][0]['marks'], 'timeSide'))->toBe($expectedSides);
})->with([
    'marks far apart' => ['0 3,9 * * *', ['after', 'after']],
    'the next one is too close' => ['0 3,4 * * *', [null, 'after']],
    'at the end of the day' => ['0 3,23 * * *', ['after', 'before']],
    'two at the end of the day' => ['0 20,23 * * *', ['after', null]],
]);

it('leaves the result of each run to the legend and the screen readers', function (): void {
    agendaTask('backup:monitor', '0 3 * * *');

    $html = Livewire::test(ScheduledTasksAgenda::class)->html();
    $visibleHtml = (string) preg_replace('~<span class="sr-only">.*?</span>~s', '', $html);

    expect(substr_count(strip_tags($visibleHtml), 'No se ejecutó'))->toBe(1)
        ->and($html)->toContain('<span class="sr-only">Revisión de los respaldos, 03:00: No se ejecutó</span>');
});

it('gives each result a shape of its own and lists in the legend only the results in use', function (): void {
    agendaTask('backup:monitor', '0 3,9,18 * * *', [['starting', '03:00:01'], ['finished', '03:00:05']]);

    $legend = (new ScheduledTasksAgenda)->getAgenda()['legend'];

    expect(array_column($legend, 'key'))->toBe(['finished', 'missed', 'upcoming'])
        ->and(array_unique(array_column($legend, 'icon'), SORT_REGULAR))->toHaveCount(3);
});

it('sums up a frequent task and tells what happened in each hour', function (): void {
    agendaTask('horizon:snapshot', '*/5 * * * *', [
        ['starting', '00:00:00'], ['finished', '00:00:01'], ['starting', '00:05:00'], ['finished', '00:05:01'],
        ['starting', '01:00:00'], ['failed', '01:00:01'],
    ]);

    Livewire::test(ScheduledTasksAgenda::class)
        ->assertSeeText([
            'Se ejecutan muchas veces al día',
            '3 ejecuciones hoy · 1 hora con fallos · 10 horas sin ejecutarse',
            'Métricas de Horizon, de 00:00 a 01:00: Terminada, 2 ejecuciones',
            'Métricas de Horizon, de 01:00 a 02:00: Fallida, 1 ejecución',
            'Métricas de Horizon, de 02:00 a 03:00: No se ejecutó',
            'Métricas de Horizon, de 23:00 a 00:00: Programada',
        ]);
});

it('lists the runs of every task by time for the narrow screens', function (): void {
    agendaTask('activity-log:purge', '30 4 * * *');
    agendaTask('backup:monitor', '0 3,9 * * *');

    $scheduledTasksAgenda = new ScheduledTasksAgenda;
    $marks = $scheduledTasksAgenda->getMarksByTime($scheduledTasksAgenda->getAgenda()['tasks']);

    expect(array_column(array_column($marks, 'mark'), 'time'))->toBe(['03:00', '04:30', '09:00']);
});

it('shows a message when no task is due today', function (): void {
    Livewire::test(ScheduledTasksAgenda::class)
        ->assertSeeText('Ninguna tarea está programada para hoy.')
        ->assertDontSeeText('Ahora, 12:00');
});

it('is only shown to administrators who can view the monitoring, and never on the dashboard', function (): void {
    expect(ScheduledTasksAgenda::canView())->toBeTrue()
        ->and(AdminFilamentTestContext::adminPanel()->getWidgets())->not->toContain(ScheduledTasksAgenda::class);

    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin);

    expect(ScheduledTasksAgenda::canView())->toBeFalse();
});
