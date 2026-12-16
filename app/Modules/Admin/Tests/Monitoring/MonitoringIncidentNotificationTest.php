<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringIncidentNotice;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Notifications\Monitoring\MonitoringIncidentNotification;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Channels\SlackWebhookChannel;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
    config()->set('app.name', 'Social Hub');
});

/**
 * The subject and the whole rendered mail of the notice, as one text.
 */
function incidentMailText(MonitoringIncident $monitoringIncident, MonitoringIncidentNotice $monitoringIncidentNotice): string
{
    $mailMessage = new MonitoringIncidentNotification($monitoringIncident, $monitoringIncidentNotice)->toMail();

    return $mailMessage->subject."\n".html_entity_decode((string) $mailMessage->render(), ENT_QUOTES);
}

/**
 * The payload of the notice as Slack receives it.
 */
function incidentSlackText(MonitoringIncident $monitoringIncident, MonitoringIncidentNotice $monitoringIncidentNotice): string
{
    $slackMessage = new MonitoringIncidentNotification($monitoringIncident, $monitoringIncidentNotice)->toSlack();

    return json_encode(
        resolve(SlackWebhookChannel::class)->buildJsonPayload($slackMessage),
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
    );
}

function resolvedRedisIncident(): MonitoringIncident
{
    return MonitoringFactories::incident()->resolved()->createOne([
        'opened_at' => CarbonImmutable::parse('2026-12-16 10:30:00'),
        'resolved_at' => CarbonImmutable::parse('2026-12-16 12:00:00'),
    ]);
}

it('says what was resolved, its severity and how long it lasted in both languages', function (string $locale, array $expectedTexts): void {
    app()->setLocale($locale);
    $monitoringIncident = resolvedRedisIncident();

    foreach ([
        incidentMailText($monitoringIncident, MonitoringIncidentNotice::Resolved),
        incidentSlackText($monitoringIncident, MonitoringIncidentNotice::Resolved),
    ] as $text) {
        foreach ($expectedTexts as $expectedText) {
            expect($text)->toContain($expectedText);
        }
    }
})->with([
    'English' => ['en', ['[Social Hub] Resolved: Redis', 'Severity: Critical', 'Duration: 1 hour 30 minutes']],
    'Spanish' => ['es', ['[Social Hub] Resuelto: Redis', 'Gravedad: Crítica', 'Duración: 1 hora 30 minutos']],
]);

it('renders the whole mail in the application language with a link to the panel', function (): void {
    app()->setLocale('es');

    $monitoringIncident = MonitoringFactories::incident()->createOne();
    $incidentUrl = MonitoringIncidentResource::getUrl('view', ['record' => $monitoringIncident], panel: 'admin');

    expect(incidentSlackText($monitoringIncident, MonitoringIncidentNotice::Opened))->toContain($incidentUrl)
        ->and(incidentMailText($monitoringIncident, MonitoringIncidentNotice::Opened))
        ->toContain('Saludos,')
        ->toContain('Todos los derechos reservados.')
        ->toContain($incidentUrl)
        ->not->toContain('<pre>')
        ->not->toContain('Regards,')
        ->not->toContain('All rights reserved.');
});

it('names who is reviewing the incident without their email', function (): void {
    $user = createUserNamed('Ana López');
    $monitoringIncident = MonitoringFactories::incident()->acknowledged()->createOne(['acknowledged_by_user_id' => $user->id]);

    $texts = [
        incidentMailText($monitoringIncident, MonitoringIncidentNotice::Acknowledged),
        incidentSlackText($monitoringIncident, MonitoringIncidentNotice::Acknowledged),
    ];

    expect($texts)->each->toContain('Ana López is reviewing the problem with Redis')
        ->and($texts)->each->not->toContain($user->email);
});

it('does not let a name mention a Slack channel', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->acknowledged()
        ->createOne(['acknowledged_by_user_id' => createUserNamed('<!channel>')->id]);

    expect(incidentSlackText($monitoringIncident, MonitoringIncidentNotice::Acknowledged))
        ->toContain('&lt;!channel&gt;')
        ->not->toContain('<!channel>');
});

it('never carries the stored message', function (MonitoringIncidentNotice $monitoringIncidentNotice): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne([
        'message' => 'redis://admin:hunter2@10.0.0.5 refused. Stack trace: #0 /var/www/app.php(12)',
    ]);

    expect([
        incidentMailText($monitoringIncident, $monitoringIncidentNotice),
        incidentSlackText($monitoringIncident, $monitoringIncidentNotice),
    ])->each->not->toContain('hunter2')->not->toContain('Stack trace')->not->toContain('/var/www');
})->with(MonitoringIncidentNotice::cases());

it('says when an incident resolved by hand still fails', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->resolvedByHand()->createOne();

    expect(incidentMailText($monitoringIncident, MonitoringIncidentNotice::Resolved))->toContain('the problem is still there')
        ->and(incidentMailText(resolvedRedisIncident(), MonitoringIncidentNotice::Resolved))->not->toContain('the problem is still there');
});

it('names the table of a growth anomaly and a target that no longer exists', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->anomaly('jobs')->createOne();
    $removedTask = MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'old:task')->createOne();
    $mailMessage = new MonitoringIncidentNotification($removedTask, MonitoringIncidentNotice::Opened)->toMail();

    expect($monitoringIncident->targetLabel())->toEndWith(' · jobs')
        ->and($mailMessage->subject)->toContain('old:task')
        ->and((string) $mailMessage->render())->toContain('old:task');
});

it('uses the channels of the incident severity and no queue', function (): void {
    config()->set('module.admin_monitoring.incidents.channels', ['critical' => ['mail', 'slack'], 'warning' => ['mail']]);

    $criticalNotification = new MonitoringIncidentNotification(MonitoringFactories::incident()->makeOne(), MonitoringIncidentNotice::Opened);
    $warningNotification = new MonitoringIncidentNotification(
        MonitoringFactories::incident()->makeOne(['severity' => MonitoringSeverity::Warning]),
        MonitoringIncidentNotice::Opened,
    );

    expect($criticalNotification->via())->toBe(['mail', 'slack'])
        ->and($warningNotification->via())->toBe(['mail'])
        ->and($criticalNotification)->not->toBeInstanceOf(ShouldQueue::class);
});
