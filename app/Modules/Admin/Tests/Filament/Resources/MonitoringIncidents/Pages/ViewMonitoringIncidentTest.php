<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentNotice;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Pages\ViewMonitoringIncident;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Schemas\MonitoringIncidentInfolist;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
});

/**
 * Open the incident's page as an administrator with the given roles.
 *
 * @return TestResponse<Response>
 */
function openIncidentPage(TestCase $testCase, int $incidentId, AdminRole ...$adminRoles): TestResponse
{
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, ...$adminRoles)
        ->saveAppAuthenticationSecret('filament-test-secret');

    return $testCase->get(MonitoringIncidentResource::getUrl('view', ['record' => $incidentId], isAbsolute: false));
}

/**
 * The value of each fact of the header's grid, by its key, with its link when it has one.
 *
 * @return array<string, array{value: string, url: string|null, color: string|null}>
 */
function incidentHeaderGrid(MonitoringIncident $monitoringIncident): array
{
    $grid = [];

    foreach (MonitoringIncidentInfolist::header($monitoringIncident)['grid'] as $fact) {
        $grid[$fact['key']] = ['value' => $fact['value'], 'url' => $fact['url'], 'color' => $fact['color']];
    }

    return $grid;
}

it('shows the header, the timeline in order and a link to the check', function (): void {
    $user = createUserNamed('Ana López');
    $monitoringIncident = MonitoringFactories::incident()->resolvedByHand()->createOne([
        'opened_at' => now()->subMinutes(90),
        'acknowledged_at' => now()->subMinutes(30),
        'acknowledged_by_user_id' => $user->id,
        'resolved_by_user_id' => $user->id,
    ]);

    foreach ([MonitoringIncidentEventType::Opened, MonitoringIncidentEventType::Acknowledged, MonitoringIncidentEventType::Resolved] as $type) {
        $monitoringIncident->events()->create(['type' => $type, 'user_id' => $type->isDoneByAdministrator() ? $user->id : null]);
    }

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertOk()
        ->assertSeeText(['Incident: Redis', 'Resolved', 'Ana López resolved it · lasted 1 hour 30 minutes', 'Taken 1 hour after it started', 'Could not connect to Redis.'])
        ->assertSeeTextInOrder(['Severity', 'Critical', 'Affected', 'Redis', 'Problem', 'Failure', 'Started', 'Duration', 'Notices'])
        ->assertSeeText('The check is still failing: if it gets worse, this incident opens again.')
        ->assertSeeTextInOrder(['Timeline', 'The problem started', 'The incident opened', 'Ana López started reviewing it', 'Ana López resolved it'])
        ->assertSeeHtml(ViewHealthCheck::getUrl(['check' => 'Redis']));
});

it('says how the incident ended', function (string $state, string $expectedText): void {
    $monitoringIncidentFactory = MonitoringFactories::incident();
    $monitoringIncident = match ($state) {
        'on its own' => $monitoringIncidentFactory->resolved()->createOne(),
        default => $monitoringIncidentFactory->resolvedByHand()->createOne(['resolved_by_user_id' => null]),
    };

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)->assertSeeText($expectedText);
})->with([
    'on its own' => ['on its own', 'Recovered on its own on Dec 16, 2026 12:00 · lasted 10 minutes'],
    'a deleted account' => ['deleted', 'A deleted account resolved it · lasted 10 minutes'],
]);

it('shows of an open incident only the facts that apply, without placeholders', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertOk()
        ->assertSeeText(['Open', 'Nobody has reviewed it for 10 minutes', 'Started', 'Dec 16, 2026 11:50', 'Duration'])
        ->assertDontSeeText(['Not yet', 'Nobody yet', 'Recovered', 'Under review'])
        ->assertDontSeeHtml('data-incident-still-failing');
});

it('says who reviews an incident under review and since when', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->acknowledged()->createOne([
        'acknowledged_at' => now()->subMinutes(30),
        'acknowledged_by_user_id' => createUserNamed('Ana López')->id,
    ]);

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertSeeText('Ana López is reviewing it · started 30 minutes ago');
});

it('says how a resolved incident ended and how long it lasted, without saying it is still failing once it recovered', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->resolvedByHand()->createOne([
        'opened_at' => now()->subHours(2),
        'resolved_at' => now()->subHour(),
        'recovered_at' => now(),
    ]);

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertSeeText('resolved it · lasted 1 hour')
        ->assertSeeTextInOrder(['Started', 'Dec 16, 2026 10:00', 'Duration', '1 hour'])
        ->assertDontSeeHtml('data-incident-still-failing');
});

it('leaves out the last message section when there is no message', function (bool $hasMessage): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne(['message' => $hasMessage ? 'Could not connect to Redis.' : null]);

    $testResponse = openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)->assertOk();

    $hasMessage ? $testResponse->assertSeeText('Last message') : $testResponse->assertDontSeeText('Last message');
})->with(['with a message' => true, 'without one' => false]);

it('shows a stored message with HTML as text', function (): void {
    $message = '<script>alert("x")</script><b>Broken</b>';
    $monitoringIncident = MonitoringFactories::incident()->createOne(['message' => $message]);
    $monitoringIncident->events()->create(['type' => MonitoringIncidentEventType::Opened, 'message' => $message]);

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertSee($message)
        ->assertSeeHtml('data-incident-timeline')
        ->assertDontSeeHtml($message);
});

it("shows the message of a health check in the panel's language, with its numbers", function (): void {
    $message = 'The disk is almost full (92.5% used).';
    $monitoringIncident = MonitoringFactories::incident()
        ->forTarget(MonitoringTargetType::HealthCheck, 'UsedDiskSpace')
        ->createOne(['message' => $message]);
    $monitoringIncident->events()->create(['type' => MonitoringIncidentEventType::Opened, 'message' => $message]);
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale('es');

    $html = Livewire::test(ViewMonitoringIncident::class, ['record' => $monitoringIncident->id])
        ->assertSeeText('El disco está casi lleno: 92,5 % usado.')
        ->assertDontSeeText($message)
        ->html();

    expect(substr_count($html, 'El disco está casi lleno: 92,5 % usado.'))->toBe(2);
});

it('shows the message of a scheduled task as it was stored', function (): void {
    $message = 'The disk is almost full (92.5% used).';
    $monitoringIncident = MonitoringFactories::incident()
        ->forTarget(MonitoringTargetType::ScheduledTask, 'backup:run')
        ->createOne(['message' => $message]);
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale('es');

    Livewire::test(ViewMonitoringIncident::class, ['record' => $monitoringIncident->id])
        ->assertSeeText($message)
        ->assertDontSeeText('El disco está casi lleno');
});

it('starts the timeline with the start of the problem and how long after it the incident opened', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne(['opened_at' => now()->subMinutes(20)]);
    MonitoringFactories::event()->for($monitoringIncident)->createOne(['created_at' => now()->subMinutes(15)]);

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertSeeTextInOrder(['December 16, 2026', 'The problem started', '11:40', 'Could not connect to Redis.', 'The incident opened', '5 minutes later', '11:45']);
});

it('offers no link to a target that no longer exists', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'old:task')->createOne();

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertOk()
        ->assertSeeText(['Incident: old:task', 'old:task (no longer exists)'])
        ->assertDontSeeText('Open the scheduled task');
});

it('takes and resolves the incident from its page and shows it in the timeline', function (): void {
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    $testable = Livewire::test(ViewMonitoringIncident::class, ['record' => $monitoringIncident->id]);
    $testable->__call('callAction', ['acknowledgeIncident']);
    $testable->assertSeeText("{$user->name} started reviewing it");
    $testable->__call('callAction', ['resolveIncident']);
    $testable->assertSeeText("{$user->name} resolved it");
    $testable->__call('assertActionHidden', ['resolveIncident']);

    expect(MonitoringIncident::query()->sole()->status)->toBe(MonitoringIncidentStatus::Resolved);
});

it('answers 404 for an unknown incident and 403 without the monitoring view', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    openIncidentPage($this, $monitoringIncident->id)->assertForbidden();
    openIncidentPage($this, $monitoringIncident->id + 1, AdminRole::AdminMonitoringReader)->assertNotFound();
});

it('shows the context of a check between the header and the timeline: its runs, its earlier incidents and its notices', function (): void {
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-16 06:20:00');
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-16 11:40:00');
    $earlier = MonitoringFactories::incident()->resolved()->createOne(['opened_at' => CarbonImmutable::parse('2026-12-10 08:00:00'), 'resolved_at' => CarbonImmutable::parse('2026-12-10 08:45:00')]);
    $monitoringIncident = MonitoringFactories::incident()->createOne(['opened_at' => CarbonImmutable::parse('2026-12-16 11:40:00')]);
    config()->set('health.notifications.enabled', true);

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertOk()
        ->assertSeeTextInOrder([
            'Incident: Redis',
            'Context of the check',
            'Its worst result of each hour from 6 hours before',
            'While the incident lasted',
            'Earlier incidents',
            '1 in 30 days',
            'Dec 10, 2026 08:00',
            'lasted 45 minutes',
            'Notices',
            'Notices are on.',
            'Timeline',
        ])
        ->assertSeeHtml(MonitoringIncidentResource::getUrl('view', ['record' => $earlier]))
        ->assertSeeHtml('ring-danger-500');
});

it('shows the context of a scheduled task with its due runs', function (): void {
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill(['name' => 'reports:send', 'type' => 'command', 'cron_expression' => '0 * * * *', 'grace_time_in_minutes' => 5, 'created_at' => now()->subMonth()])->save();
    $monitoringIncident = MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'reports:send')->createOne(['opened_at' => CarbonImmutable::parse('2026-12-16 11:00:00')]);

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertOk()
        ->assertSeeText(['Context of the task', 'Its due runs from before it started until it recovered', 'It had no incidents before this one.'])
        ->assertSeeHtml('data-incident-runs');
});

it('says when the target is no longer registered instead of its runs, and keeps its earlier incidents', function (): void {
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'RetiredCheck')->resolved()->createOne(['opened_at' => now()->subDays(3)]);
    $monitoringIncident = MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'RetiredCheck')->createOne();

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertOk()
        ->assertSeeText('The "RetiredCheck" check is no longer registered, so there are no runs to show.', escape: false)
        ->assertDontSeeHtml('data-incident-runs')
        ->assertSeeText('1 in 30 days');
});

it('says until when the notices of the target are silenced, by whom and why', function (): void {
    config()->set('health.notifications.enabled', true);
    $user = createUserNamed('Ana López');
    MonitoringFactories::target()->silenced(CarbonImmutable::parse('2026-12-16 18:00:00'))->createOne(['silenced_by_user_id' => $user->id]);
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertOk()
        ->assertSeeTextInOrder(['Notices', 'Silenced until Dec 16, 2026 18:00', 'Silenced by Ana López', 'Reason', 'Planned maintenance', 'Timeline']);
});

it('says that the notices are off, even for a silenced target', function (): void {
    config()->set('health.notifications.enabled', false);
    MonitoringFactories::target()->silenced()->createOne();
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertOk()
        ->assertSeeTextInOrder(['Notices', 'The panel notices are off.', 'Timeline'])
        ->assertDontSeeText('Silenced until');
});

it('describes the page by the type of its target', function (MonitoringTargetType $monitoringTargetType, string $targetKey, string $description): void {
    $monitoringIncident = MonitoringFactories::incident()->forTarget($monitoringTargetType, $targetKey)->createOne();

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertOk()
        ->assertSeeText($description);
})->with([
    'check' => [MonitoringTargetType::HealthCheck, 'Redis', 'What happened with this check, how it behaved before and during the problem, and what the team did.'],
    'scheduled task' => [MonitoringTargetType::ScheduledTask, 'backup:run', 'What happened with this scheduled task, how it behaved before and during the problem, and what the team did.'],
]);

it('gives the header the six facts of its grid in order, with how many notices were sent', function (): void {
    config()->set('health.notifications.enabled', true);
    $monitoringIncident = MonitoringFactories::incident()->createOne(['opened_at' => now()->subMinutes(90)]);
    MonitoringFactories::event()->for($monitoringIncident)->notified(MonitoringIncidentNotice::Opened)->createOne();
    MonitoringFactories::event()->for($monitoringIncident)->notified(MonitoringIncidentNotice::Escalated)->createOne();

    $header = MonitoringIncidentInfolist::header($monitoringIncident);

    expect(array_column($header['grid'], 'label'))->toBe(['Severity', 'Affected', 'Problem', 'Started', 'Duration', 'Notices'])
        ->and(incidentHeaderGrid($monitoringIncident))->toBe([
            'severity' => ['value' => 'Critical', 'url' => null, 'color' => 'danger'],
            'target' => ['value' => 'Redis', 'url' => ViewHealthCheck::getUrl(['check' => 'Redis'], panel: 'admin'), 'color' => null],
            'problem' => ['value' => 'Failure', 'url' => null, 'color' => null],
            'started' => ['value' => 'Dec 16, 2026 10:30', 'url' => null, 'color' => null],
            'duration' => ['value' => '1 hour 30 minutes', 'url' => null, 'color' => null],
            'notices' => ['value' => '2 sent', 'url' => null, 'color' => null],
        ])
        ->and($header['takenAfter'])->toBeNull();
});

it('says in the grid that a target no longer exists, without a link', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'old:task')->createOne();

    expect(incidentHeaderGrid($monitoringIncident)['target'])->toBe(['value' => 'old:task (no longer exists)', 'url' => null, 'color' => null]);
});

it('says in the grid that the notices are silenced or off', function (bool $isEnabled, string $value, string $color): void {
    config()->set('health.notifications.enabled', $isEnabled);
    MonitoringFactories::target()->silenced()->createOne();
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    expect(incidentHeaderGrid($monitoringIncident)['notices'])->toBe(['value' => $value, 'url' => null, 'color' => $color]);
})->with([
    'silenced' => [true, 'Silenced', 'warning'],
    'off, even when silenced' => [false, 'Off', 'gray'],
]);

it('says how long after it started someone took it, also a deleted account', function (bool $isUserDeleted): void {
    $user = createUserNamed('Ana López');
    $monitoringIncident = MonitoringFactories::incident()->createOne([
        'status' => MonitoringIncidentStatus::Acknowledged,
        'opened_at' => now()->subMinutes(90),
        'acknowledged_at' => now()->subMinutes(65),
        'acknowledged_by_user_id' => $user->id,
    ]);

    if ($isUserDeleted) {
        $user->delete();
    }

    $header = MonitoringIncidentInfolist::header($monitoringIncident->refresh());

    expect($header['takenAfter'])->toBe('Taken 25 minutes after it started')
        ->and($header['description'])->toStartWith($isUserDeleted ? 'A deleted account' : 'Ana López');
})->with(['present user' => false, 'deleted user' => true]);

it('shows the timeline with its phases, its filters with their counts, its entries by kind and its summary', function (): void {
    config()->set('health.notifications.enabled', true);
    $user = createUserNamed('Ana López');
    $monitoringIncident = MonitoringFactories::incident()->createOne([
        'status' => MonitoringIncidentStatus::Acknowledged,
        'opened_at' => now()->subMinutes(40),
        'acknowledged_at' => now()->subMinutes(20),
        'acknowledged_by_user_id' => $user->id,
    ]);
    MonitoringFactories::event()->for($monitoringIncident)->createOne(['created_at' => now()->subMinutes(38)]);
    MonitoringFactories::event()->for($monitoringIncident)->notified(MonitoringIncidentNotice::Opened)->createOne(['created_at' => now()->subMinutes(38)]);
    MonitoringFactories::event()->for($monitoringIncident)->createOne(['type' => MonitoringIncidentEventType::Acknowledged, 'user_id' => $user->id, 'message' => null, 'created_at' => now()->subMinutes(20)]);
    MonitoringFactories::event()->for($monitoringIncident)->note($user, "Restarted <b>Redis</b>.\nWatching it.")->createOne(['created_at' => now()->subMinutes(5)]);

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertOk()
        ->assertSeeText('Everything that happened with the incident, from oldest to newest: status changes, notices sent and team notes.')
        ->assertSeeTextInOrder(['Started', 'Opened', '2 minutes later', 'Taken', '18 minutes later', 'Resolved', 'Pending'])
        ->assertSeeTextInOrder(['All', '5', 'Changes', '3', 'Notices', '1', 'Notes', '1'])
        ->assertSeeTextInOrder(['The opening notice was sent', 'Ana López started reviewing it', '15 minutes later', 'Note by Ana López'])
        ->assertSeeHtml('Restarted &lt;b&gt;Redis&lt;/b&gt;.')
        ->assertSeeHtml('data-incident-timeline-entry="note"')
        ->assertSeeTextInOrder(['Response times', 'Until someone took it', '20 minutes', 'Until it was resolved', 'Still in review'])
        ->assertSeeTextInOrder(['Team activity', 'Reviewing it · 11:40', 'Ana López', 'Notes', '1', 'Notices sent', '1'])
        ->assertSeeHtml('data-incident-summary-person="reviewing"')
        ->assertDontSeeHtml('data-incident-summary-person="resolved"')
        ->assertDontSeeHtml('data-incident-no-notices')
        ->assertDontSeeHtml('data-incident-no-notes');
});

it('shows the pictures of the people in the timeline and links their names to their profiles only for whoever may view users', function (bool $mayViewUsers): void {
    $user = createUserNamed('Ana López');
    $monitoringIncident = MonitoringFactories::incident()->resolved()->createOne([
        'acknowledged_at' => now()->subMinutes(20),
        'acknowledged_by_user_id' => $user->id,
        'resolved_at' => now()->subMinutes(10),
        'resolved_by_user_id' => $user->id,
    ]);
    MonitoringFactories::event()->for($monitoringIncident)->createOne(['type' => MonitoringIncidentEventType::Acknowledged, 'user_id' => $user->id, 'message' => null, 'created_at' => now()->subMinutes(20)]);
    MonitoringFactories::event()->for($monitoringIncident)->note($user, 'Restarted Redis.')->createOne(['created_at' => now()->subMinutes(5)]);
    $profileLink = 'href="'.UserResource::getUrl('view', ['record' => $user]).'"';
    $adminRoles = $mayViewUsers ? [AdminRole::AdminMonitoringReader, AdminRole::AdminUsersReader] : [AdminRole::AdminMonitoringReader];

    $testResponse = openIncidentPage($this, $monitoringIncident->id, ...$adminRoles)
        ->assertOk()
        ->assertSeeText(['Ana López started reviewing it', 'Note by Ana López'])
        ->assertSeeTextInOrder(['Team activity', 'Reviewed it · 11:40', 'Ana López', 'Resolved it · 11:50', 'Ana López'])
        ->assertSeeHtml('alt="Profile picture of Ana López"');

    expect(substr_count((string) $testResponse->getContent(), $profileLink))->toBe($mayViewUsers ? 6 : 0);
})->with(['who may view users' => [true], 'who may not' => [false]]);

it('shows under the header who reviewed and who resolved the incident, and no strip when nobody took it', function (): void {
    $user = createUserNamed('Ana López');
    $monitoringIncident = MonitoringFactories::incident()->resolved()->createOne([
        'acknowledged_at' => now()->subMinutes(20),
        'acknowledged_by_user_id' => $user->id,
        'resolved_at' => now()->subMinutes(10),
        'resolved_by_user_id' => $user->id,
    ]);
    $recoveredIncident = MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->resolved()->createOne([
        'acknowledged_at' => now()->subMinutes(20),
        'acknowledged_by_user_id' => $user->id,
        'resolved_at' => now()->subMinutes(5),
        'resolved_by_user_id' => null,
        'recovered_at' => now()->subMinutes(5),
    ]);
    $openIncident = MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Horizon')->createOne();

    expect(array_column(MonitoringIncidentInfolist::header($monitoringIncident)['people'], 'label'))->toBe(['Reviewed it · 11:40', 'Resolved it · 11:50'])
        ->and(array_column(MonitoringIncidentInfolist::header($recoveredIncident)['people'], 'role'))->toBe(['reviewed'])
        ->and(MonitoringIncidentInfolist::header($openIncident)['people'])
        ->toBeEmpty();

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader, AdminRole::AdminUsersReader)
        ->assertOk()
        ->assertSeeHtml('data-incident-header-person="reviewed"')
        ->assertSeeHtml('data-incident-header-person="resolved"')
        ->assertSeeHtml('href="'.UserResource::getUrl('view', ['record' => $user]).'"');
    $this->get(MonitoringIncidentResource::getUrl('view', ['record' => $openIncident->id], isAbsolute: false))
        ->assertOk()
        ->assertDontSeeHtml('data-incident-header-people');
});

it('says in the timeline why no notice was sent, and that nobody added notes', function (bool $isEnabled, string $reason, string $text): void {
    config()->set('health.notifications.enabled', $isEnabled);
    MonitoringFactories::target()->silenced()->createOne();
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertOk()
        ->assertSeeHtml('data-incident-no-notices="'.$reason.'"')
        ->assertSeeText([$text, 'Nobody has added notes yet.']);
})->with([
    'silenced' => [true, 'silenced', 'No notice was sent: the affected item is silenced.'],
    'off' => [false, 'off', 'No notice was sent: notices are off.'],
]);
