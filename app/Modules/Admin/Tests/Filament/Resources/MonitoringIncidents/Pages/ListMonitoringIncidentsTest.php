<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Pages\ListMonitoringIncidents;
use App\Modules\Admin\Jobs\GenerateMonitoringReport;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
});

function actingAsIncidentReader(TestCase $testCase): void
{
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');
}

/**
 * The keys of the incidents, as the table gives them.
 *
 * @return list<string>
 */
function incidentKeys(MonitoringIncident ...$monitoringIncidents): array
{
    return array_values(array_map(FilamentTableRecords::recordKey(...), $monitoringIncidents));
}

it('lists the active incidents first with their translated name and duration', function (): void {
    actingAsIncidentReader($this);

    $monitoringIncident = MonitoringFactories::incident()->resolved()->createOne(['opened_at' => now()->subMinutes(5)]);
    $oldActive = MonitoringFactories::incident()->anomaly('activity_log')->createOne(['opened_at' => now()->subDays(2)]);
    $newActive = MonitoringFactories::incident()->acknowledged()->createOne([
        'opened_at' => now()->subMinutes(90),
        'acknowledged_by_user_id' => createUserNamed('Ana López')->id,
    ]);

    expect(FilamentTableRecords::shownKeys(Livewire::test(ListMonitoringIncidents::class), MonitoringIncident::class))
        ->toBe(incidentKeys($newActive, $oldActive, $monitoringIncident));

    $this->get(MonitoringIncidentResource::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeText(['Incidents', 'Redis', ' · activity_log', '1 hour 30 minutes', 'Under review', 'Ana López', 'Nobody yet']);
});

it('narrows the list by each filter', function (string $filter, string $value, array $expectedTargets): void {
    actingAsIncidentReader($this);

    MonitoringFactories::incident()->createOne();
    MonitoringFactories::incident()->anomaly()->createOne(['opened_at' => now()->subDays(10)]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'database-backup')->resolved()->createOne(['opened_at' => now()->subDays(3)]);

    $testable = Livewire::test(ListMonitoringIncidents::class);
    $testable->__call('filterTable', [$filter, $value]);

    $shownTargets = MonitoringIncident::query()
        ->whereKey(FilamentTableRecords::shownKeys($testable, MonitoringIncident::class))
        ->orderBy('id')
        ->pluck('target_key')
        ->all();

    expect($shownTargets)->toBe($expectedTargets);
})->with([
    'status' => ['status', 'resolved', ['database-backup']],
    'severity' => ['severity', 'warning', ['DatabaseTableSize']],
    'type' => ['target_type', 'scheduled_task', ['database-backup']],
    'problem' => ['kind', 'anomaly', ['DatabaseTableSize']],
    'last day' => ['period', 'day', ['Redis']],
    'last week' => ['period', 'week', ['Redis', 'database-backup']],
    'any period' => ['period', 'all', ['Redis', 'DatabaseTableSize', 'database-backup']],
]);

it('marks the active incidents whose target is silenced now', function (): void {
    actingAsIncidentReader($this);

    MonitoringFactories::target()->silenced(CarbonImmutable::parse('2026-12-17 09:30:00'))->createOne();
    MonitoringFactories::incident()->createOne();

    $this->get(MonitoringIncidentResource::getUrl(isAbsolute: false))->assertSeeText('Silenced until Dec 17, 2026 09:30');

    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:30:00'));

    $this->get(MonitoringIncidentResource::getUrl(isAbsolute: false))->assertDontSeeText('Silenced until');
});

it('does not query the database once per incident', function (): void {
    actingAsIncidentReader($this);
    $countQueries = static function (): int {
        DB::flushQueryLog();
        Livewire::test(ListMonitoringIncidents::class);

        return \count(DB::getQueryLog());
    };

    MonitoringFactories::incident()->acknowledged()->createOne();
    DB::enableQueryLog();
    Livewire::test(ListMonitoringIncidents::class);
    $queriesForOne = $countQueries();

    foreach (['Queue', 'Horizon', 'Reverb'] as $checkName) {
        MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, $checkName)->acknowledged()->createOne();
    }

    expect($countQueries())->toBe($queriesForOne);
});

it('shows the stored name of a check that no longer exists', function (): void {
    actingAsIncidentReader($this);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'RetiredCheck')->resolved()->createOne();

    $this->get(MonitoringIncidentResource::getUrl(isAbsolute: false))->assertOk()->assertSeeText('RetiredCheck');
});

it('shows the empty state without incidents', function (): void {
    actingAsIncidentReader($this);

    $this->get(MonitoringIncidentResource::getUrl(isAbsolute: false))->assertOk()->assertSeeText('No incidents');
});

it('forbids the list and hides it from the navigation without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(MonitoringIncidentResource::getUrl(isAbsolute: false))->assertForbidden();
    $this->get('/admin')->assertOk()->assertDontSeeHtml('/admin/monitoring-incidents');
});

it('exports the incidents report of the chosen period', function (): void {
    actingAsIncidentReader($this);
    Queue::fake();

    $testable = Livewire::test(ListMonitoringIncidents::class);
    $testable->__call('mountAction', ['requestReport']);
    $testable
        ->set('mountedActions.0.data.period_days', 90)
        ->call('callMountedAction')
        ->assertSet('mountedActions', []);

    expect(MonitoringReport::query()->sole()->toArray())->toMatchArray([
        'type' => 'incidents',
        'target_key' => null,
        'period_days' => 90,
    ]);
    Queue::assertPushed(GenerateMonitoringReport::class, 1);
});

it('rejects a report period that was tampered with', function (): void {
    actingAsIncidentReader($this);
    Queue::fake();

    $testable = Livewire::test(ListMonitoringIncidents::class);
    $testable->__call('mountAction', ['requestReport']);
    $testable
        ->set('mountedActions.0.data.period_days', 8)
        ->call('callMountedAction')
        ->assertHasErrors('mountedActions.0.data.period_days');

    expect(MonitoringReport::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});
