<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringIncidentKind;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\User\Enums\PreferredLocale;
use Illuminate\Support\Facades\Config;
use Spatie\Health\Checks\Check;
use Spatie\Health\Facades\Health;

/**
 * The channels of each severity as the module's configuration builds them with the given addresses.
 *
 * @return array<array-key, mixed>
 */
function incidentChannelsWith(string $mailAddress, string $slackWebhookUrl): array
{
    $channels = data_get(configWithEnvironment('../app/Modules/Admin/config/monitoring', [
        'HEALTH_TO_ADDRESS' => $mailAddress,
        'HEALTH_SLACK_WEBHOOK_URL' => $slackWebhookUrl,
    ]), 'incidents.channels');

    throw_unless(is_array($channels), LogicException::class, 'The incidents have no channels.');

    return $channels;
}

it('ranks a critical severity above a warning, and both above none', function (): void {
    expect(MonitoringSeverity::Critical->isHigherThan(MonitoringSeverity::Warning))->toBeTrue()
        ->and(MonitoringSeverity::Warning->isHigherThan(MonitoringSeverity::Critical))->toBeFalse()
        ->and(MonitoringSeverity::Warning->isHigherThan(MonitoringSeverity::Warning))->toBeFalse()
        ->and(MonitoringSeverity::Warning->isHigherThan(null))->toBeTrue();
});

it('names every case in the current language', function (PreferredLocale $preferredLocale): void {
    app()->setLocale($preferredLocale->value);

    foreach ([
        'severities' => MonitoringSeverity::cases(),
        'target_types' => MonitoringTargetType::cases(),
        'statuses' => MonitoringIncidentStatus::cases(),
        'kinds' => MonitoringIncidentKind::cases(),
    ] as $group => $cases) {
        foreach ($cases as $case) {
            expect($case->label())->toBe(translatedTextIn($preferredLocale, "admin/monitoring.incidents.{$group}.{$case->value}"));
        }
    }
})->with([PreferredLocale::ENGLISH, PreferredLocale::SPANISH]);

it('sends each severity only through its configured channels', function (string $mailAddress, string $slackWebhookUrl, array $criticalChannels, array $warningChannels): void {
    expect(incidentChannelsWith($mailAddress, $slackWebhookUrl))->toBe([
        MonitoringSeverity::Critical->value => $criticalChannels,
        MonitoringSeverity::Warning->value => $warningChannels,
    ]);
})->with([
    'mail and Slack' => ['ops@example.test', 'https://hooks.slack.test/services/T000/B000/XXXX', ['mail', 'slack'], ['mail']],
    'mail only' => ['ops@example.test', '', ['mail'], ['mail']],
    'Slack only' => ['', 'https://hooks.slack.test/services/T000/B000/XXXX', ['slack'], []],
    'neither' => ['', '', [], []],
]);

it('only lists registered health checks as critical', function (): void {
    $registeredCheckNames = Health::registeredChecks()->map(static fn (Check $check): string => $check->getName())->all();
    $criticalCheckNames = Config::array('module.admin_monitoring.incidents.critical_targets.'.MonitoringTargetType::HealthCheck->value);

    expect($criticalCheckNames)->not->toBeEmpty();

    foreach ($criticalCheckNames as $criticalCheckName) {
        expect($registeredCheckNames)->toContain($criticalCheckName);
    }
});
