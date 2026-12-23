<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Pages\ListMonitoringIncidents;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Admin\Jobs\GenerateMonitoringReport;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Enums\UserImageType;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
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

/**
 * The keys of the incidents the inbox shows in the tab.
 *
 * @return list<string>
 */
function incidentKeysInTab(string $tab): array
{
    return FilamentTableRecords::shownKeys(Livewire::test(ListMonitoringIncidents::class)->set('activeTab', $tab), MonitoringIncident::class);
}

/**
 * Earlier incidents of the target in the last days, already resolved, so that it repeats with its open one.
 */
function earlierIncidentsOf(string $checkName, int $count): void
{
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, $checkName)->resolved()->count($count)->create(['opened_at' => now()->subDays(2)]);
}

/**
 * The checks whose incidents the waiting tab shows with the given filters on.
 *
 * @param  array<string, mixed>  $filters
 * @return list<string>
 */
function waitingTargetsFilteredBy(array $filters): array
{
    $testable = Livewire::test(ListMonitoringIncidents::class)->set('activeTab', 'waiting');

    foreach ($filters as $filter => $value) {
        $testable->__call('filterTable', [$filter, $value]);
    }

    return array_values(MonitoringIncident::query()
        ->whereKey(FilamentTableRecords::shownKeys($testable, MonitoringIncident::class))
        ->orderBy('id')
        ->get()
        ->map(static fn (MonitoringIncident $monitoringIncident): string => $monitoringIncident->target_key)
        ->all());
}

it('shows in each tab only the incidents of its status, newest first, and counts them', function (): void {
    actingAsIncidentReader($this);

    $monitoringIncident = MonitoringFactories::incident()->createOne(['opened_at' => now()->subDays(2)]);
    $newerOpen = MonitoringFactories::incident()->anomaly()->createOne(['opened_at' => now()->subMinutes(5)]);
    $acknowledged = MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->acknowledged()->createOne();
    $resolved = MonitoringFactories::incident()->resolved()->createOne();
    $resolvedByHand = MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Horizon')->resolvedByHand()->createOne(['opened_at' => now()->subDay()]);

    $tabs = new ListMonitoringIncidents()->getTabs();

    expect(incidentKeysInTab('waiting'))->toBe(incidentKeys($newerOpen, $monitoringIncident))
        ->and(incidentKeysInTab('reviewing'))->toBe(incidentKeys($acknowledged))
        ->and(incidentKeysInTab('resolved'))->toBe(incidentKeys($resolved, $resolvedByHand))
        ->and(array_map(static fn (Tab $tab): mixed => $tab->getBadge(), $tabs))->toBe(['waiting' => '2', 'reviewing' => '1', 'resolved' => '2'])
        ->and($tabs['waiting']->getBadgeColor())->toBe('danger')
        ->and($tabs['reviewing']->getBadgeTooltip())->toBe('One incident');
});

it('sums up above the tabs what waits and how long the team took in the last 30 days', function (): void {
    actingAsIncidentReader($this);
    MonitoringFactories::incident()->createOne();
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->createOne(['severity' => MonitoringSeverity::Warning]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Horizon')->resolvedByHand()->createOne([
        'opened_at' => now()->subHours(2),
        'acknowledged_at' => now()->subHours(2)->addMinutes(15),
        'resolved_at' => now()->subHour(),
    ]);

    $cards = new ListMonitoringIncidents()->summaryCards();

    expect(array_map(static fn (array $card): array => [$card['label'], $card['value'], $card['detail'], $card['tone']], $cards))->toBe([
        ['Unresolved', '2', '1 critical', 'danger'],
        ['Until someone takes it', '15 minutes', 'Average of 1 incident · 30 days', 'gray'],
        ['Until it is resolved', '1 hour', 'Average of 1 incident · 30 days', 'gray'],
    ]);

    $this->get(MonitoringIncidentResource::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeTextInOrder(['Unresolved', '1 critical', 'Until someone takes it', '15 minutes', 'Until it is resolved', 'Waiting for someone']);
});

it('says when nothing waits and that there is no response time without data', function (): void {
    actingAsIncidentReader($this);
    app()->setLocale('es');
    MonitoringFactories::incident()->resolvedByHand()->createOne([
        'opened_at' => now()->subDays(40),
        'acknowledged_at' => now()->subDays(40),
        'resolved_at' => now()->subDays(39),
    ]);

    $cards = new ListMonitoringIncidents()->summaryCards();

    expect(array_map(static fn (array $card): array => [$card['value'], $card['detail'], $card['tone'], $card['isMissing']], $cards))->toBe([
        ['0', 'Nada espera a alguien', 'success', false],
        ['Sin datos', 'Nadie tomó un incidente en 30 días', 'gray', true],
        ['Sin datos', 'No se resolvió ninguno en 30 días', 'gray', true],
    ]);
});

it('does not paint the summary red when no unresolved incident is critical', function (): void {
    actingAsIncidentReader($this);
    MonitoringFactories::incident()->createOne(['severity' => MonitoringSeverity::Warning]);

    expect(new ListMonitoringIncidents()->summaryCards()[0])->toMatchArray(['detail' => 'None is critical', 'tone' => 'gray']);
});

it('opens on the incidents waiting for someone when there is any, and on the ones under review otherwise', function (bool $hasOpenIncident, string $tab): void {
    actingAsIncidentReader($this);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->acknowledged()->createOne();

    if ($hasOpenIncident) {
        MonitoringFactories::incident()->createOne();
    }

    Livewire::test(ListMonitoringIncidents::class)->assertSet('activeTab', $tab);
})->with([
    'with one waiting' => [true, 'waiting'],
    'with none waiting' => [false, 'reviewing'],
]);

it('says under each target its type, its problem and its last message', function (): void {
    actingAsIncidentReader($this);
    MonitoringFactories::incident()->createOne(['message' => str_repeat('Connection refused. ', 10)]);

    $this->get(MonitoringIncidentResource::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeText(['Redis', 'Health check · Failure · Connection refused.', 'Started', '10 minutes'])
        ->assertDontSeeText(str_repeat('Connection refused. ', 5));
});

it('says who reviews each incident under review and since when', function (): void {
    actingAsIncidentReader($this);
    MonitoringFactories::incident()->acknowledged()->createOne([
        'acknowledged_at' => now()->subHour(),
        'acknowledged_by_user_id' => createUserNamed('Ana López')->id,
    ]);

    Livewire::withQueryParams(['tab' => 'reviewing'])->test(ListMonitoringIncidents::class)
        ->assertSeeTextInOrder(['Ana López', '1 hour ago'])
        ->assertDontSeeText('is reviewing it');
});

it('shows the reviewer with their profile picture and links to their profile for whoever may view users', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    Storage::fake((string) config('media-library.disk_name'));
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminUsersReader)
        ->saveAppAuthenticationSecret('filament-test-secret');
    $user = createUserNamed('Ana López');
    $user->addMedia(UploadedFile::fake()->image('ana.jpg'))->toMediaCollection(UserImageType::PROFILE_PICTURE->value());
    MonitoringFactories::incident()->acknowledged()->createOne(['acknowledged_by_user_id' => $user->id]);

    Livewire::withQueryParams(['tab' => 'reviewing'])->test(ListMonitoringIncidents::class)
        ->assertSeeHtml('href="'.UserResource::getUrl('view', ['record' => $user]).'"')
        ->assertSeeHtml('src="'.url($user->getFirstMediaUrl(UserImageType::PROFILE_PICTURE->value())).'"')
        ->assertSeeHtml('alt="Profile picture of Ana López"');
});

it('shows the reviewer without a link to whoever may not view users, and a deleted reviewer as a deleted account', function (): void {
    actingAsIncidentReader($this);
    $user = createUserNamed('Ana López');
    MonitoringFactories::incident()->acknowledged()->createOne(['acknowledged_by_user_id' => $user->id]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->acknowledged()->createOne(['acknowledged_by_user_id' => null]);

    Livewire::withQueryParams(['tab' => 'reviewing'])->test(ListMonitoringIncidents::class)
        ->assertSeeText('Ana López')
        ->assertSeeHtml('src="'.url(User::DEFAULT_PROFILE_PICTURE_PATH).'"')
        ->assertDontSeeHtml('href="'.UserResource::getUrl('view', ['record' => $user]).'"')
        ->assertSeeText('A deleted account');
});

it('reads the reviewers and their pictures without a query per incident', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    Storage::fake((string) config('media-library.disk_name'));
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminUsersReader)
        ->saveAppAuthenticationSecret('filament-test-secret');
    $reviewedIncident = static function (string $checkName): void {
        $user = createUser();
        $user->addMedia(UploadedFile::fake()->image($checkName.'.jpg'))->toMediaCollection(UserImageType::PROFILE_PICTURE->value());
        MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, $checkName)->acknowledged()->createOne(['acknowledged_by_user_id' => $user->id]);
    };
    $countQueries = static function (): int {
        DB::flushQueryLog();
        Livewire::withQueryParams(['tab' => 'reviewing'])->test(ListMonitoringIncidents::class);

        return \count(DB::getQueryLog());
    };

    $reviewedIncident('Redis');
    DB::enableQueryLog();
    Livewire::withQueryParams(['tab' => 'reviewing'])->test(ListMonitoringIncidents::class);
    $queriesForOne = $countQueries();

    foreach (['Queue', 'Horizon', 'Reverb'] as $checkName) {
        $reviewedIncident($checkName);
    }

    expect($countQueries())->toBe($queriesForOne);
});

it('says how each resolved incident ended', function (): void {
    actingAsIncidentReader($this);
    $user = createUserNamed('Ana López');
    MonitoringFactories::incident()->resolved()->createOne(['opened_at' => now()->subMinutes(30)]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->resolvedByHand()->createOne(['opened_at' => now()->subMinutes(20), 'resolved_by_user_id' => $user->id]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Horizon')->resolvedByHand()->createOne([
        'opened_at' => now()->subMinutes(10),
        'resolved_by_user_id' => $user->id,
        'recovered_at' => now(),
    ]);

    Livewire::withQueryParams(['tab' => 'resolved'])->test(ListMonitoringIncidents::class)
        ->assertSeeTextInOrder(['Ana López resolved it', 'The problem is still there', 'Recovered on its own']);
});

it('keeps the severity, type, problem and period filters inside each tab', function (string $tab, string $filter, string $value, array $expectedTargets): void {
    actingAsIncidentReader($this);

    MonitoringFactories::incident()->createOne();
    MonitoringFactories::incident()->anomaly()->createOne(['opened_at' => now()->subDays(10)]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'database-backup')->resolved()->createOne(['opened_at' => now()->subDays(3)]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'prune-logs')->resolved()->createOne(['opened_at' => now()->subDays(20)]);

    $testable = Livewire::test(ListMonitoringIncidents::class)->set('activeTab', $tab);
    $testable->__call('filterTable', [$filter, $value]);

    $shownTargets = MonitoringIncident::query()
        ->whereKey(FilamentTableRecords::shownKeys($testable, MonitoringIncident::class))
        ->orderBy('id')
        ->pluck('target_key')
        ->all();

    expect($shownTargets)->toBe($expectedTargets);
})->with([
    'severity' => ['waiting', 'severity', 'warning', ['DatabaseTableSize']],
    'type' => ['waiting', 'target_type', 'health_check', ['Redis', 'DatabaseTableSize']],
    'problem' => ['waiting', 'kind', 'anomaly', ['DatabaseTableSize']],
    'last day' => ['waiting', 'period', 'day', ['Redis']],
    'last week of the resolved' => ['resolved', 'period', 'week', ['database-backup']],
    'any period of the resolved' => ['resolved', 'period', 'all', ['database-backup', 'prune-logs']],
]);

it('says under a target that opened 3 incidents this week how many times it repeated, and nothing under the rest', function (): void {
    actingAsIncidentReader($this);
    MonitoringFactories::incident()->createOne();
    earlierIncidentsOf('Redis', 2);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->createOne(['message' => 'The queue is slow.']);
    earlierIncidentsOf('Queue', 1);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->resolved()->createOne(['opened_at' => now()->subDays(8)]);

    $html = Livewire::test(ListMonitoringIncidents::class)->set('activeTab', 'waiting')->html();

    expect($html)->toMatch('/Could not connect to Redis\.<span[^>]*It opened 3 incidents in the last 7 days[^>]*data-repeats/')
        ->and($html)->toContain('Repeated 3 times this week')
        ->and($html)->toContain('The queue is slow.')
        ->and($html)->not->toMatch('/The queue is slow\.<span/')
        ->and($html)->not->toContain('Repeated 2 times');
});

it('keeps only the targets that repeat, together with the other filters', function (): void {
    actingAsIncidentReader($this);
    MonitoringFactories::incident()->createOne();
    earlierIncidentsOf('Redis', 2);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Horizon')->createOne(['severity' => MonitoringSeverity::Warning]);
    earlierIncidentsOf('Horizon', 2);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->createOne(['severity' => MonitoringSeverity::Warning]);

    expect(waitingTargetsFilteredBy(['repeating' => true]))->toBe(['Redis', 'Horizon'])
        ->and(waitingTargetsFilteredBy(['repeating' => true, 'severity' => 'warning']))->toBe(['Horizon']);
});

it('says that nothing repeats when only those are shown and none does', function (): void {
    actingAsIncidentReader($this);
    MonitoringFactories::incident()->createOne();

    $testable = Livewire::test(ListMonitoringIncidents::class)->set('activeTab', 'waiting');
    $testable->__call('filterTable', ['repeating', true]);

    $testable->assertSeeText('Nothing affected repeats this week.');

    expect(FilamentTableRecords::shownKeys($testable, MonitoringIncident::class))
        ->toBeEmpty();
});

it('has no status filter, since each tab is a status', function (): void {
    actingAsIncidentReader($this);

    $component = Livewire::test(ListMonitoringIncidents::class)->instance();

    throw_unless($component instanceof ListMonitoringIncidents, LogicException::class, 'The page must be the incidents list.');

    expect($component->getTable()->getFilter('status'))->toBeNull();
});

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
        earlierIncidentsOf($checkName, 2);
    }

    expect($countQueries())->toBe($queriesForOne);
});

it('shows the stored name of a check that no longer exists', function (): void {
    actingAsIncidentReader($this);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'RetiredCheck')->resolved()->createOne();

    $this->get(MonitoringIncidentResource::getUrl(parameters: ['tab' => 'resolved'], isAbsolute: false))->assertOk()->assertSeeText('RetiredCheck');
});

it('shows the empty state of each tab', function (string $tab, array $texts): void {
    actingAsIncidentReader($this);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->acknowledged()->createOne();
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Horizon')->acknowledged()->createOne();

    Livewire::withQueryParams(['tab' => $tab])->test(ListMonitoringIncidents::class)
        ->assertSeeText($texts);
})->with([
    'waiting, with two under review' => ['waiting', ['Nothing is waiting for someone', 'When a health check or a scheduled task fails, the incident appears here. 2 incidents are still in review.']],
    'resolved' => ['resolved', ['No resolved incidents yet', 'Incidents resolved by hand or that recovered on their own appear here.']],
]);

it('shows the tab under review empty without incidents', function (): void {
    actingAsIncidentReader($this);

    $this->get(MonitoringIncidentResource::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeText(['Nobody is reviewing an incident', 'Incidents someone starts reviewing appear here.'])
        ->assertDontSeeText('still in review');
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
