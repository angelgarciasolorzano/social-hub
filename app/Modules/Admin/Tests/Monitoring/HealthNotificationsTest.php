<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;
use Spatie\Health\Facades\Health;
use Spatie\Health\Notifications\CheckFailedNotification;
use Spatie\Health\Notifications\Notifiable;

/**
 * Uses the health configuration built with the given addresses, with notifications on.
 *
 * @param  array<string, string>  $environment
 */
function useHealthNotificationsWith(array $environment): void
{
    config()->set('health', configWithEnvironment('health', ['HEALTH_NOTIFICATIONS_ENABLED' => 'true', ...$environment]));
}

/**
 * A check that always ends with the given status and message.
 */
function healthCheckEndingWith(string $status, string $name): Check
{
    $check = $status === 'warning'
        ? new class extends Check
        {
            public function run(): Result
            {
                return Result::make()->warning('Getting close to the limit.');
            }
        }
    : new class extends Check
    {
        public function run(): Result
        {
            return Result::make()->failed('Something broke.');
        }
    };

    return $check->name($name);
}

function runHealthCheckCommand(): void
{
    expect(Artisan::call('health:check'))->toBe(0);
}

beforeEach(function (): void {
    Notification::fake();
    Health::clearChecks()->checks([healthCheckEndingWith('failed', 'BrokenService')]);
});

it('sends a failing check by mail and to Slack when both are configured', function (): void {
    useHealthNotificationsWith([
        'HEALTH_TO_ADDRESS' => 'ops@example.test',
        'HEALTH_SLACK_WEBHOOK_URL' => 'https://hooks.slack.test/services/T000/B000/XXXX',
    ]);

    runHealthCheckCommand();

    Notification::assertSentTo(
        resolve(Notifiable::class),
        CheckFailedNotification::class,
        static fn (CheckFailedNotification $checkFailedNotification, array $channels): bool => $channels === ['mail', 'slack'],
    );
});

it('sends only through the channel that is configured', function (array $environment, array $expectedChannels): void {
    /** @var array<string, string> $environment */
    useHealthNotificationsWith($environment);

    runHealthCheckCommand();

    Notification::assertSentTo(
        resolve(Notifiable::class),
        CheckFailedNotification::class,
        static fn (CheckFailedNotification $checkFailedNotification, array $channels): bool => $channels === $expectedChannels,
    );
})->with([
    'mail only' => [['HEALTH_TO_ADDRESS' => 'ops@example.test', 'HEALTH_SLACK_WEBHOOK_URL' => ''], ['mail']],
    'Slack only' => [['HEALTH_TO_ADDRESS' => '', 'HEALTH_SLACK_WEBHOOK_URL' => 'https://hooks.slack.test/services/T000/B000/XXXX'], ['slack']],
]);

it('builds no channel when neither address is configured', function (): void {
    $healthConfig = configWithEnvironment('health', ['HEALTH_TO_ADDRESS' => '', 'HEALTH_SLACK_WEBHOOK_URL' => '']);

    expect(data_get($healthConfig, 'notifications.notifications.'.CheckFailedNotification::class))->toBe([]);
});

it('sends nothing while notifications are off', function (): void {
    config()->set('health', configWithEnvironment('health', [
        'HEALTH_NOTIFICATIONS_ENABLED' => 'false',
        'HEALTH_TO_ADDRESS' => 'ops@example.test',
        'HEALTH_SLACK_WEBHOOK_URL' => 'https://hooks.slack.test/services/T000/B000/XXXX',
    ]));

    runHealthCheckCommand();

    Notification::assertNothingSent();
});

it('does not repeat the notice within 60 minutes and sends it again after them', function (): void {
    useHealthNotificationsWith(['HEALTH_TO_ADDRESS' => 'ops@example.test', 'HEALTH_SLACK_WEBHOOK_URL' => '']);

    runHealthCheckCommand();
    $this->travel(59)->minutes();
    runHealthCheckCommand();

    Notification::assertSentToTimes(resolve(Notifiable::class), CheckFailedNotification::class, 1);

    $this->travel(2)->minutes();
    runHealthCheckCommand();

    Notification::assertSentToTimes(resolve(Notifiable::class), CheckFailedNotification::class, 2);
});

it('does not notify about a warning', function (): void {
    Health::clearChecks()->checks([healthCheckEndingWith('warning', 'AlmostFullDisk')]);
    useHealthNotificationsWith(['HEALTH_TO_ADDRESS' => 'ops@example.test', 'HEALTH_SLACK_WEBHOOK_URL' => '']);

    runHealthCheckCommand();

    Notification::assertNothingSent();
});
