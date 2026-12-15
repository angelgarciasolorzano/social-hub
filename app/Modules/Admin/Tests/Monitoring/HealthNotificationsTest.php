<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;
use Spatie\Health\Facades\Health;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

it('stores a failing check without sending the notice of the package, since its incident is announced instead', function (): void {
    Notification::fake();
    config()->set('health', configWithEnvironment('health', [
        'HEALTH_NOTIFICATIONS_ENABLED' => 'true',
        'HEALTH_TO_ADDRESS' => 'ops@example.test',
        'HEALTH_SLACK_WEBHOOK_URL' => 'https://hooks.slack.test/services/T000/B000/XXXX',
    ]));
    Health::clearChecks()->checks([
        new class extends Check
        {
            public function run(): Result
            {
                return Result::make()->failed('Something broke.');
            }
        },
    ]);

    expect(Artisan::call('health:check'))->toBe(0)
        ->and(HealthCheckResultHistoryItem::query()->sole()->status)->toBe('failed');

    Notification::assertNothingSent();
});
