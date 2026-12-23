<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Pages\ViewMonitoringIncident;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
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
        ->assertSeeText(['Incident: Redis', 'Resolved', 'Ana López resolved it · lasted 1 hour 30 minutes', 'Critical', 'Health check · Failure', 'Could not connect to Redis.'])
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

it('says when someone resolved an incident and when its problem went away later', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->resolvedByHand()->createOne([
        'opened_at' => now()->subHours(2),
        'resolved_at' => now()->subHour(),
        'recovered_at' => now(),
    ]);

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertSeeTextInOrder(['Started', 'Dec 16, 2026 10:00', 'Duration', 'Resolved', 'Dec 16, 2026 11:00', 'Recovered', 'Dec 16, 2026 12:00'])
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
        ->assertSeeTextInOrder(['The problem started', 'Dec 16, 2026 11:40', 'Could not connect to Redis.', 'The incident opened', '5 minutes later', 'Dec 16, 2026 11:45']);
});

it('offers no link to a target that no longer exists', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'old:task')->createOne();

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertOk()
        ->assertSeeText('Incident: old:task')
        ->assertDontSeeText('Open the scheduled task');
});

it('takes and resolves the incident from its page and shows it in the timeline', function (): void {
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    $testable = Livewire::test(ViewMonitoringIncident::class, ['record' => $monitoringIncident->id]);
    $testable->__call('callAction', ['acknowledgeIncident']);
    $testable->assertSee("{$user->name} started reviewing it");
    $testable->__call('callAction', ['resolveIncident']);
    $testable->assertSee("{$user->name} resolved it");
    $testable->__call('assertActionHidden', ['resolveIncident']);

    expect(MonitoringIncident::query()->sole()->status)->toBe(MonitoringIncidentStatus::Resolved);
});

it('answers 404 for an unknown incident and 403 without the monitoring view', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    openIncidentPage($this, $monitoringIncident->id)->assertForbidden();
    openIncidentPage($this, $monitoringIncident->id + 1, AdminRole::AdminMonitoringReader)->assertNotFound();
});
