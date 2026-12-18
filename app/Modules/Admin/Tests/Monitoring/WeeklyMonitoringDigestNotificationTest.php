<?php

declare(strict_types=1);

use App\Modules\Admin\Data\MonitoringPeriodSummaryData;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Pages\Dashboard;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Notifications\Monitoring\WeeklyMonitoringDigestNotification;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Channels\SlackWebhookChannel;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00:00'));
    config()->set('app.name', 'Social Hub');
});

/**
 * @param  array<string, float>  $availability
 * @param  list<MonitoringIncident>  $incidents
 * @param  array<string, int>  $taskFailures
 * @param  list<float>  $databaseSizes
 */
function weeklyDigest(
    array $availability = [],
    array $incidents = [],
    array $taskFailures = [],
    array $databaseSizes = [],
    ?CarbonImmutable $newestBackupAt = null,
): WeeklyMonitoringDigestNotification {
    $firstDay = CarbonImmutable::parse('2026-12-07');

    return new WeeklyMonitoringDigestNotification(new MonitoringPeriodSummaryData(
        firstDay: $firstDay,
        lastDay: CarbonImmutable::parse('2026-12-13'),
        healthCheckAvailability: $availability,
        incidents: $incidents,
        taskFailures: $taskFailures,
        databaseSizes: array_map(
            static fn (float $size, int $dayOffset): array => ['at' => $firstDay->addDays($dayOffset), 'value' => $size],
            $databaseSizes,
            array_keys($databaseSizes),
        ),
        newestBackupAt: $newestBackupAt,
    ));
}

/**
 * The subject and the whole rendered mail of the digest, as one text.
 */
function digestMailText(WeeklyMonitoringDigestNotification $weeklyMonitoringDigestNotification): string
{
    $mailMessage = $weeklyMonitoringDigestNotification->toMail();

    return $mailMessage->subject."\n".html_entity_decode((string) $mailMessage->render(), ENT_QUOTES);
}

/**
 * The payload of the digest as Slack receives it.
 */
function digestSlackText(WeeklyMonitoringDigestNotification $weeklyMonitoringDigestNotification): string
{
    return json_encode(
        resolve(SlackWebhookChannel::class)->buildJsonPayload($weeklyMonitoringDigestNotification->toSlack()),
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
    );
}

/**
 * @return list<string>
 */
function digestTexts(WeeklyMonitoringDigestNotification $weeklyMonitoringDigestNotification): array
{
    return [digestMailText($weeklyMonitoringDigestNotification), digestSlackText($weeklyMonitoringDigestNotification)];
}

function digestIncident(string $targetKey, MonitoringSeverity $monitoringSeverity = MonitoringSeverity::Critical): MonitoringIncident
{
    return MonitoringFactories::incident()
        ->forTarget(MonitoringTargetType::HealthCheck, $targetKey)
        ->createOne(['severity' => $monitoringSeverity, 'opened_at' => CarbonImmutable::parse('2026-12-14 06:30:00')]);
}

it('shows the same figures by mail and in Slack in both languages', function (string $locale, array $expectedTexts): void {
    app()->setLocale($locale);

    $texts = digestTexts(weeklyDigest(
        availability: ['Redis' => 100.0, 'Horizon' => 99.4],
        incidents: [digestIncident('Redis')],
        taskFailures: ['horizon:snapshot' => 3],
        databaseSizes: [1.25, 1.3, 1.5],
        newestBackupAt: CarbonImmutable::parse('2026-12-13 01:00:00'),
    ));

    foreach ([...$expectedTexts, Dashboard::getUrl(panel: 'admin')] as $expectedText) {
        expect($texts)->each->toContain($expectedText);
    }

    expect($texts)->each->not->toContain('admin/monitoring.');
})->with([
    'English' => ['en', [
        '[Social Hub] Weekly summary: Dec 7, 2026 to Dec 13, 2026',
        'Horizon: 99.4 %',
        '1 incident',
        '1 is still unresolved',
        'Redis: Critical, 1 hour 30 minutes',
        ': 3 failures',
        'It went from 1.25 GB to 1.5 GB.',
        'Latest backup: Dec 13, 2026',
    ]],
    'Spanish' => ['es', [
        '[Social Hub] Resumen semanal: del 7 dic. 2026 al 13 dic. 2026',
        'Horizon: 99,4 %',
        '1 incidente',
        '1 sigue sin resolver',
        'Redis: Crítica, 1 hora 30 minutos',
        ': 3 fallos',
        'Pasó de 1,25 GB a 1,5 GB.',
        'Último respaldo: 13 dic. 2026',
    ]],
]);

it('says that a week went well instead of showing empty lists', function (): void {
    $texts = digestTexts(weeklyDigest(availability: ['Redis' => 100.0], databaseSizes: [1.0]));

    expect($texts)->each
        ->toContain('Every check was healthy the whole week.')
        ->toContain('There were no incidents.')
        ->toContain('No task failed.')
        ->toContain('There are not enough measurements to compare.')
        ->toContain('The date of the latest backup is not known.');
});

it('does not say the checks were healthy when there are no results', function (): void {
    $texts = digestTexts(weeklyDigest());

    expect($texts)->each->toContain('There are no health check results for the week.')
        ->and($texts)->each->not->toContain('Every check was healthy');
});

it('lists only some incidents, the critical ones first, and counts the rest', function (): void {
    $incidents = array_map(
        static fn (int $number): MonitoringIncident => digestIncident("Warning{$number}", MonitoringSeverity::Warning),
        range(1, WeeklyMonitoringDigestNotification::INCIDENTS_LIMIT + 1),
    );
    $incidents[] = digestIncident('Redis');

    $texts = digestTexts(weeklyDigest(incidents: $incidents));

    foreach (['7 incidents', 'Redis: Critical', 'Warning4', 'And 2 more'] as $expectedText) {
        expect($texts)->each->toContain($expectedText);
    }

    expect($texts)->each->not->toContain('Warning5');
});

it('never carries the stored message of an incident', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne([
        'message' => 'redis://admin:hunter2@10.0.0.5 refused. Stack trace: #0 /var/www/app.php(12)',
    ]);

    $texts = digestTexts(weeklyDigest(incidents: [$monitoringIncident]));

    expect($texts)->each->not->toContain('hunter2')
        ->and($texts)->each->not->toContain('Stack trace');
});

it('does not let a stored name mention a Slack channel', function (): void {
    expect(digestSlackText(weeklyDigest(taskFailures: ['<!channel>' => 1])))
        ->toContain('&lt;!channel&gt;')
        ->not->toContain('<!channel>');
});

it('renders the whole mail in the application language', function (): void {
    app()->setLocale('es');

    expect(digestMailText(weeklyDigest()))
        ->toContain('Saludos,')
        ->toContain('Todos los derechos reservados.')
        ->toContain('<h2')
        ->not->toContain('<pre');
});

it('uses the channels of the digest and no queue', function (): void {
    config()->set('module.admin_monitoring.digest.channels', ['slack']);

    expect(weeklyDigest()->via())->toBe(['slack'])
        ->and(weeklyDigest())->not->toBeInstanceOf(ShouldQueue::class);
});
