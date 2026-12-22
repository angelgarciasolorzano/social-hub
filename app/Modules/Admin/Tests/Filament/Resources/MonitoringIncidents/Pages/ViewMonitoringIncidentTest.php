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

it('shows the summary, the timeline in order and a link to the check', function (): void {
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
        ->assertSeeText(['Incident: Redis', 'Critical', '1 hour 30 minutes', 'Could not connect to Redis.'])
        ->assertSeeText('It was resolved by hand, but the problem is still there.')
        ->assertSeeTextInOrder(['The incident opened', 'Ana López started reviewing it', 'Ana López resolved it'])
        ->assertSeeHtml(ViewHealthCheck::getUrl(['check' => 'Redis']));
});

it('says who resolved the incident', function (string $state, string $expectedText): void {
    $monitoringIncidentFactory = MonitoringFactories::incident();
    $monitoringIncident = match ($state) {
        'on its own' => $monitoringIncidentFactory->resolved()->createOne(),
        default => $monitoringIncidentFactory->resolvedByHand()->createOne(['resolved_by_user_id' => null]),
    };

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)->assertSeeText($expectedText);
})->with([
    'on its own' => ['on its own', 'Resolved on its own'],
    'a deleted account' => ['deleted', 'Deleted user'],
]);

it('shows a stored message with HTML as text', function (): void {
    $message = '<script>alert("x")</script><b>Broken</b>';
    $monitoringIncident = MonitoringFactories::incident()->createOne(['message' => $message]);
    $monitoringIncident->events()->create(['type' => MonitoringIncidentEventType::Opened, 'message' => $message]);

    openIncidentPage($this, $monitoringIncident->id, AdminRole::AdminMonitoringReader)
        ->assertSee($message)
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
