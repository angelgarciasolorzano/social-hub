<?php

declare(strict_types=1);

use App\Modules\Admin\Notifications\Monitoring\MonitoringUnavailableNotification;
use App\Modules\Admin\Services\MonitoringNoticeSender;
use App\Modules\Admin\Tests\Support\FakeNotificationChannel;
use Illuminate\Support\Facades\Exceptions;

const NOTICE_WEBHOOK_URL = 'https://hooks.slack.test/services/T000/B000/SECRET';

beforeEach(function (): void {
    Exceptions::fake();
    config()->set('health.notifications.slack.webhook_url', NOTICE_WEBHOOK_URL);

    $this->mailChannel = FakeNotificationChannel::replace('mail');
    $this->slackChannel = FakeNotificationChannel::replace('slack');
});

/**
 * @param  list<string>  $channels
 */
function sendMonitoringNotice(array $channels = ['mail', 'slack']): bool
{
    return resolve(MonitoringNoticeSender::class)->send(new MonitoringUnavailableNotification, $channels, 'the test');
}

it('sends the notice only through the given channels', function (): void {
    expect(sendMonitoringNotice(['mail']))->toBeTrue()
        ->and($this->mailChannel->notices())->toBe(['unavailable'])
        ->and($this->slackChannel->notices())
        ->toBeEmpty();
});

it('still sends through the second channel when the first one fails', function (): void {
    $this->mailChannel->failure = 'Connection refused';

    expect(sendMonitoringNotice())->toBeTrue()
        ->and($this->slackChannel->notices())->toBe(['unavailable']);

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(static fn (RuntimeException $runtimeException): bool => $runtimeException->getMessage() === 'The notice of the test could not be sent by mail: Connection refused');
});

it('does not count as sent when every channel fails, and reports each one', function (): void {
    $this->mailChannel->failure = 'Connection refused';
    $this->slackChannel->failure = 'Connection refused';

    expect(sendMonitoringNotice())->toBeFalse();

    Exceptions::assertReportedCount(2);
});

it('does not count as sent without channels', function (): void {
    expect(sendMonitoringNotice([]))->toBeFalse();

    Exceptions::assertNothingReported();
});

it('never reports the address of the Slack webhook', function (): void {
    $this->slackChannel->failure = 'Client error: `POST '.NOTICE_WEBHOOK_URL.'` resulted in a `404 Not Found` response';

    sendMonitoringNotice();

    Exceptions::assertReported(static fn (RuntimeException $runtimeException): bool => str_contains($runtimeException->getMessage(), '[webhook]')
        && ! str_contains((string) $runtimeException, 'SECRET'));
});

it('writes the notice in the application language and leaves the current one as it was', function (): void {
    config()->set('module.admin_monitoring.incidents.locale', 'en');
    app()->setLocale('es');

    sendMonitoringNotice(['mail']);

    expect($this->mailChannel->sent)->toBe([['notice' => 'unavailable', 'locale' => 'en']])
        ->and(app()->getLocale())->toBe('es');
});

it('knows whether the notices are on', function (bool $isEnabled): void {
    config()->set('health.notifications.enabled', $isEnabled);

    expect(resolve(MonitoringNoticeSender::class)->isEnabled())->toBe($isEnabled);
})->with([true, false]);
