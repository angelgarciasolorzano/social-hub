<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Services\MonitoringIncidentNotifier;
use App\Modules\Admin\Tests\Support\FakeNotificationChannel;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Exceptions;

const INCIDENT_WEBHOOK_URL = 'https://hooks.slack.test/services/T000/B000/SECRET';

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
    Exceptions::fake();

    config()->set('health.notifications.enabled', true);
    config()->set('health.notifications.slack.webhook_url', INCIDENT_WEBHOOK_URL);
    config()->set('module.admin_monitoring.incidents.channels', ['critical' => ['mail', 'slack'], 'warning' => ['mail']]);

    $this->mailChannel = FakeNotificationChannel::replace('mail');
    $this->slackChannel = FakeNotificationChannel::replace('slack');
});

function notifyPendingIncidents(int $passes = 1): void
{
    for ($pass = 0; $pass < $passes; $pass++) {
        resolve(MonitoringIncidentNotifier::class)->notifyPending();
    }
}

/**
 * Resolve the incident as when its target recovers.
 */
function recoverIncident(MonitoringIncident $monitoringIncident): void
{
    $monitoringIncident->refresh()->update([
        'status' => MonitoringIncidentStatus::Resolved,
        'active_key' => null,
        'resolved_at' => now(),
        'recovered_at' => now(),
    ]);
}

it('announces a critical incident once when it opens and once when it is resolved', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    notifyPendingIncidents(passes: 3);
    recoverIncident($monitoringIncident);
    notifyPendingIncidents(passes: 3);

    expect($this->mailChannel->notices())->toBe(['opened', 'resolved'])
        ->and($this->slackChannel->notices())->toBe(['opened', 'resolved']);
});

it('announces a warning only by mail, and by every channel when it gets worse', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne(['severity' => MonitoringSeverity::Warning]);

    notifyPendingIncidents(passes: 2);

    expect($this->mailChannel->notices())->toBe(['opened'])
        ->and($this->slackChannel->notices())
        ->toBeEmpty();

    $monitoringIncident->refresh()->update(['severity' => MonitoringSeverity::Critical]);
    notifyPendingIncidents(passes: 2);

    expect($this->mailChannel->notices())->toBe(['opened', 'escalated'])
        ->and($this->slackChannel->notices())->toBe(['escalated']);
});

it('announces a silenced target only once its silence ends and the incident is still open', function (): void {
    MonitoringFactories::target()->silenced(CarbonImmutable::parse('2026-12-16 14:00:00'))->createOne();
    MonitoringFactories::incident()->createOne();

    notifyPendingIncidents();

    expect($this->mailChannel->notices())
        ->toBeEmpty();

    $this->travelTo(CarbonImmutable::parse('2026-12-16 14:00:00'));
    notifyPendingIncidents();

    expect($this->mailChannel->notices())->toBe(['opened']);
});

it('never announces an incident that opened and was resolved in silence', function (): void {
    MonitoringFactories::target()->silenced(CarbonImmutable::parse('2026-12-16 14:00:00'))->createOne();
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    notifyPendingIncidents();
    recoverIncident($monitoringIncident);
    $this->travelTo(CarbonImmutable::parse('2026-12-16 15:00:00'));
    notifyPendingIncidents();

    expect($this->mailChannel->notices())
        ->toBeEmpty()
        ->and($this->slackChannel->notices())
        ->toBeEmpty();
});

it('sends the mail and reports the failure when only Slack fails, without its secret address', function (): void {
    $this->slackChannel->failure = 'Client error: `POST '.INCIDENT_WEBHOOK_URL.'` resulted in a `404 Not Found` response';
    MonitoringFactories::incident()->createOne();

    notifyPendingIncidents(passes: 2);

    expect($this->mailChannel->notices())->toBe(['opened']);

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(static fn (RuntimeException $runtimeException): bool => str_contains($runtimeException->getMessage(), '404 Not Found')
        && ! str_contains((string) $runtimeException, 'SECRET'));
});

it('tries again on the next pass when every channel failed', function (): void {
    $this->mailChannel->failure = 'Connection refused';
    $this->slackChannel->failure = 'Connection refused';
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    notifyPendingIncidents();
    $monitoringIncident->refresh();

    expect($monitoringIncident->notified_severity)->toBeNull();

    $this->mailChannel->failure = null;
    $this->slackChannel->failure = null;
    notifyPendingIncidents(passes: 2);

    expect($this->mailChannel->notices())->toBe(['opened'])
        ->and($this->slackChannel->notices())->toBe(['opened']);
});

it('sends nothing and marks nothing as sent while the notices are off', function (): void {
    config()->set('health.notifications.enabled', false);
    $monitoringIncident = MonitoringFactories::incident()->acknowledged()->createOne();

    notifyPendingIncidents();
    resolve(MonitoringIncidentNotifier::class)->notifyAcknowledged($monitoringIncident);
    $monitoringIncident->refresh();

    expect($this->mailChannel->notices())
        ->toBeEmpty()
        ->and($monitoringIncident->notified_severity)->toBeNull();
});

it('announces who is reviewing an incident, except on a silenced target', function (bool $isSilenced, array $expectedNotices): void {
    if ($isSilenced) {
        MonitoringFactories::target()->silenced()->createOne();
    }

    resolve(MonitoringIncidentNotifier::class)->notifyAcknowledged(MonitoringFactories::incident()->acknowledged()->createOne());

    expect($this->mailChannel->notices())->toBe($expectedNotices)
        ->and($this->slackChannel->notices())->toBe($expectedNotices);
})->with([
    'with notices' => [false, ['acknowledged']],
    'silenced' => [true, []],
]);

it('writes the notices in the application language whatever the current one is', function (): void {
    config()->set('module.admin_monitoring.incidents.locale', 'en');
    app()->setLocale('es');

    resolve(MonitoringIncidentNotifier::class)->notifyAcknowledged(MonitoringFactories::incident()->acknowledged()->createOne());

    expect($this->mailChannel->sent)->toBe([['notice' => 'acknowledged', 'locale' => 'en']])
        ->and(app()->getLocale())->toBe('es');
});
