<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Pages\ListMonitoringIncidents;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Pages\ViewMonitoringIncident;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringIncidentEvent;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\FakeNotificationChannel;
use App\Modules\Admin\Tests\Support\FilamentTableRecords;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);

    config()->set('health.notifications.enabled', true);
    config()->set('module.admin_monitoring.incidents.channels', ['critical' => ['mail', 'slack'], 'warning' => ['mail']]);

    $this->mailChannel = FakeNotificationChannel::replace('mail');
    $this->slackChannel = FakeNotificationChannel::replace('slack');
});

/**
 * The inbox open on the tab of the incident's status, where its row is.
 *
 * @return Testable<ListMonitoringIncidents>
 */
function incidentInbox(MonitoringIncident $monitoringIncident): Testable
{
    $tab = array_search($monitoringIncident->status, ListMonitoringIncidents::TAB_STATUSES, true);

    return Livewire::test(ListMonitoringIncidents::class)->set('activeTab', $tab);
}

/**
 * Run the action on the incident's row.
 */
function callIncidentAction(string $action, MonitoringIncident $monitoringIncident): void
{
    incidentInbox($monitoringIncident)
        ->__call('callAction', [TestAction::make($action)->table($monitoringIncident)]);

    $monitoringIncident->refresh();
}

it('takes a critical incident, shows who did and announces it', function (): void {
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    callIncidentAction('acknowledgeIncident', $monitoringIncident);

    Notification::assertNotified('You are now reviewing this incident.');

    expect($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Acknowledged)
        ->and($monitoringIncident->acknowledged_by_user_id)->toBe($user->id)
        ->and($this->mailChannel->notices())->toBe(['acknowledged'])
        ->and($this->slackChannel->notices())->toBe(['acknowledged']);

    incidentInbox($monitoringIncident)->assertSee($user->name);
});

it('keeps the incident taken when its notice fails', function (): void {
    Exceptions::fake();
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $this->mailChannel->failure = 'Connection refused';
    $this->slackChannel->failure = 'Connection refused';
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    callIncidentAction('acknowledgeIncident', $monitoringIncident);

    Notification::assertNotified('You are now reviewing this incident.');

    expect($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Acknowledged);
});

it('resolves an incident, also one under review, without sending a notice itself', function (bool $isAcknowledged): void {
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $monitoringIncidentFactory = MonitoringFactories::incident();
    $monitoringIncident = ($isAcknowledged ? $monitoringIncidentFactory->acknowledged() : $monitoringIncidentFactory)->createOne();

    callIncidentAction('resolveIncident', $monitoringIncident);

    Notification::assertNotified('The incident was resolved.');

    expect($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Resolved)
        ->and($monitoringIncident->resolved_by_user_id)->toBe($user->id)
        ->and($this->mailChannel->notices())
        ->toBeEmpty();
})->with(['open' => false, 'under review' => true]);

it('offers each action only while it makes sense and to who may use it', function (AdminRole $adminRole, string $state, array $visibleActions): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, $adminRole);
    $monitoringIncidentFactory = MonitoringFactories::incident();
    $monitoringIncident = match ($state) {
        'acknowledged' => $monitoringIncidentFactory->acknowledged()->createOne(),
        'resolved' => $monitoringIncidentFactory->resolvedByHand()->createOne(),
        default => $monitoringIncidentFactory->createOne(),
    };

    $testable = incidentInbox($monitoringIncident);

    foreach (['acknowledgeIncident', 'resolveIncident'] as $action) {
        $testable->__call(
            in_array($action, $visibleActions, true) ? 'assertActionVisible' : 'assertActionHidden',
            [TestAction::make($action)->table($monitoringIncident)],
        );
    }
})->with([
    'operator, open' => [AdminRole::AdminMonitoringOperator, 'open', ['acknowledgeIncident', 'resolveIncident']],
    'operator, under review' => [AdminRole::AdminMonitoringOperator, 'acknowledged', ['resolveIncident']],
    'operator, resolved' => [AdminRole::AdminMonitoringOperator, 'resolved', []],
    'reader, open' => [AdminRole::AdminMonitoringReader, 'open', []],
]);

it('adds a note from the detail of an incident, in any status, and shows it in the timeline with its author', function (string $state): void {
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $monitoringIncidentFactory = MonitoringFactories::incident();
    $monitoringIncident = ($state === 'resolved' ? $monitoringIncidentFactory->resolvedByHand() : $monitoringIncidentFactory)->createOne();

    $testable = Livewire::test(ViewMonitoringIncident::class, ['record' => $monitoringIncident->id]);
    $testable->__call('callAction', ['addIncidentNote', ['note' => '  Restarted <b>Redis</b>.  ']]);
    $testable->__call('assertHasNoActionErrors', []);
    $testable->assertSeeText("Note by {$user->name}")->assertSee('Restarted &lt;b&gt;Redis&lt;/b&gt;.', escape: false);

    Notification::assertNotified('The note was added to the timeline.');

    expect(MonitoringIncidentEvent::query()->sole()->message)->toBe('Restarted <b>Redis</b>.')
        ->and($monitoringIncident->refresh()->status)->toBe($state === 'resolved' ? MonitoringIncidentStatus::Resolved : MonitoringIncidentStatus::Open);
})->with(['open', 'resolved']);

it('says under the field when the note is missing or too long and keeps nothing', function (string $note, string $error): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    $testable = Livewire::test(ViewMonitoringIncident::class, ['record' => $monitoringIncident->id]);
    $testable->__call('callAction', ['addIncidentNote', ['note' => $note]]);
    $testable->__call('assertHasActionErrors', [['note' => [$error]]]);

    expect(MonitoringIncidentEvent::query()->count())->toBe(0);
})->with([
    'empty' => ['   ', 'Write the note.'],
    'too long' => [str_repeat('a', MonitoringIncidentEvent::NOTE_MAX_LENGTH + 1), 'The note may not have more than 1000 characters.'],
]);

it('does not offer notes to a monitoring reader', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    Livewire::test(ViewMonitoringIncident::class, ['record' => $monitoringIncident->id])
        ->__call('assertActionHidden', ['addIncidentNote']);
});

it('resolves the selected incidents together and takes them out of the tab', function (string $tab): void {
    $user = AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $monitoringIncidentFactory = MonitoringFactories::incident();

    if ($tab === 'reviewing') {
        $monitoringIncidentFactory = $monitoringIncidentFactory->acknowledged();
    }

    $selected = [
        $monitoringIncidentFactory->createOne(),
        $monitoringIncidentFactory->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->createOne(),
    ];
    $notSelected = $monitoringIncidentFactory->forTarget(MonitoringTargetType::HealthCheck, 'Horizon')->createOne();

    $testable = Livewire::test(ListMonitoringIncidents::class)->set('activeTab', $tab);
    $testable->__call('selectTableRecords', [$selected]);
    $testable->__call('callAction', [TestAction::make('resolveIncidents')->table()->bulk()]);

    Notification::assertNotified('2 incidents resolved.');

    expect(MonitoringIncident::query()->where('status', MonitoringIncidentStatus::Resolved)->where('resolved_by_user_id', $user->id)->pluck('id')->sort()->values()->all())
        ->toBe(array_map(static fn (MonitoringIncident $monitoringIncident): int => $monitoringIncident->id, $selected))
        ->and(FilamentTableRecords::shownKeys($testable, MonitoringIncident::class))->toBe([(string) $notSelected->id]);
})->with(['waiting', 'reviewing']);

it('leaves out an incident someone else resolved after it was selected', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);
    $monitoringIncident = MonitoringFactories::incident()->createOne();
    $resolvedMeanwhile = MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->createOne();

    $testable = Livewire::test(ListMonitoringIncidents::class)->set('activeTab', 'waiting');
    $testable->__call('selectTableRecords', [[$monitoringIncident, $resolvedMeanwhile]]);

    $resolvedMeanwhile->update(['status' => MonitoringIncidentStatus::Resolved, 'resolved_at' => now()]);
    $testable->__call('callAction', [TestAction::make('resolveIncidents')->table()->bulk()]);

    Notification::assertNotified('1 incident resolved.');

    expect($monitoringIncident->refresh()->status)->toBe(MonitoringIncidentStatus::Resolved)
        ->and($resolvedMeanwhile->refresh()->resolved_by_user_id)->toBeNull()
        ->and(MonitoringIncidentEvent::query()->count())->toBe(1);
});

it('offers the selection only in the active tabs and only to who may resolve', function (AdminRole $adminRole, string $tab, bool $isOffered): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, $adminRole);
    MonitoringFactories::incident()->createOne();

    $testable = Livewire::test(ListMonitoringIncidents::class)->set('activeTab', $tab);
    $testable->__call($isOffered ? 'assertActionVisible' : 'assertActionHidden', [TestAction::make('resolveIncidents')->table()->bulk()]);

    $component = $testable->instance();
    assert($component instanceof ListMonitoringIncidents);

    expect($component->getTable()->isSelectionEnabled())->toBe($isOffered);
})->with([
    'operator, waiting' => [AdminRole::AdminMonitoringOperator, 'waiting', true],
    'operator, under review' => [AdminRole::AdminMonitoringOperator, 'reviewing', true],
    'operator, resolved' => [AdminRole::AdminMonitoringOperator, 'resolved', false],
    'reader, waiting' => [AdminRole::AdminMonitoringReader, 'waiting', false],
]);
