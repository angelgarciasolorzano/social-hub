<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentNotice;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Services\MonitoringIncidentTimeline;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 18:30:00'));
});

/**
 * An incident whose problem started at 18:04 and whose incident opened at the given time, with the first message.
 */
function incidentOpenedAt(string $openedAt, string $message = 'Could not connect to Redis.'): MonitoringIncident
{
    $monitoringIncident = MonitoringFactories::incident()->createOne(['opened_at' => CarbonImmutable::parse('2026-12-22 18:04:00')]);
    MonitoringFactories::event()->for($monitoringIncident)->createOne(['message' => $message, 'created_at' => CarbonImmutable::parse($openedAt)]);

    return $monitoringIncident;
}

it('starts with the start of the problem and its message, then the opening with how long after it came', function (): void {
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:07:00');

    $entries = resolve(MonitoringIncidentTimeline::class)->entries($monitoringIncident);

    expect($entries)->toHaveCount(2)
        ->and($entries[0])->toMatchArray([
            'key' => 'started',
            'icon' => Heroicon::OutlinedExclamationTriangle,
            'tone' => 'danger',
            'title' => 'The problem started',
            'date' => 'Dec 22, 2026 18:04',
            'ago' => '26 minutes ago',
            'badge' => null,
            'detail' => ['label' => 'Message', 'text' => 'Could not connect to Redis.'],
        ])
        ->and($entries[1])->toMatchArray([
            'icon' => Heroicon::OutlinedBellAlert,
            'title' => 'The incident opened',
            'date' => 'Dec 22, 2026 18:07',
            'badge' => ['label' => '3 minutes later', 'icon' => 'heroicon-m-clock'],
            'detail' => null,
        ]);
});

it('leaves out the wait when the incident opened in the same minute the problem started', function (): void {
    $entries = resolve(MonitoringIncidentTimeline::class)->entries(incidentOpenedAt('2026-12-22 18:04:40'));

    expect($entries[1]['badge'])->toBeNull();
});

it('follows with each stored event in the order it was recorded, with its own message', function (): void {
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:04:00');
    $user = createUserNamed('Ana López');
    MonitoringFactories::event()->for($monitoringIncident)->createOne([
        'type' => MonitoringIncidentEventType::Escalated,
        'severity' => MonitoringSeverity::Critical,
        'message' => 'Redis is down.',
        'created_at' => CarbonImmutable::parse('2026-12-22 18:15:00'),
    ]);
    MonitoringFactories::event()->for($monitoringIncident)->doneBy($user, MonitoringIncidentEventType::Acknowledged)->createOne(['created_at' => CarbonImmutable::parse('2026-12-22 18:20:00')]);
    MonitoringFactories::event()->for($monitoringIncident)->doneBy($user, MonitoringIncidentEventType::Resolved)->createOne(['created_at' => CarbonImmutable::parse('2026-12-22 18:25:00')]);

    $entries = resolve(MonitoringIncidentTimeline::class)->entries($monitoringIncident);

    expect(array_column($entries, 'title'))->toBe([
        'The problem started',
        'The incident opened',
        'The severity went up to Critical',
        'Ana López started reviewing it',
        'Ana López resolved it',
    ])
        ->and(array_column($entries, 'tone'))->toBe(['danger', 'danger', 'danger', 'warning', 'success'])
        ->and($entries[2]['detail'])->toBe(['label' => 'Message', 'text' => 'Redis is down.'])
        ->and($entries[3]['detail'])->toBeNull();
});

it('says a deleted account did what an administrator did, without failing', function (): void {
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:04:00');
    $user = createUserNamed('Ana López');
    MonitoringFactories::event()->for($monitoringIncident)->doneBy($user, MonitoringIncidentEventType::Acknowledged)->createOne(['created_at' => CarbonImmutable::parse('2026-12-22 18:20:00')]);
    $user->delete();

    expect(resolve(MonitoringIncidentTimeline::class)->entries($monitoringIncident->refresh())[2]['title'])
        ->toBe('A deleted account started reviewing it');
});

it('shows a health check message in the panel language and a scheduled task message as it was stored', function (MonitoringTargetType $monitoringTargetType, string $expectedMessage): void {
    app()->setLocale('es');
    $monitoringIncident = MonitoringFactories::incident()->forTarget($monitoringTargetType, 'Backups')->createOne(['opened_at' => CarbonImmutable::parse('2026-12-22 18:04:00')]);
    MonitoringFactories::event()->for($monitoringIncident)->createOne(['message' => 'No backups found.', 'created_at' => CarbonImmutable::parse('2026-12-22 18:04:00')]);

    expect(resolve(MonitoringIncidentTimeline::class)->entries($monitoringIncident)[0]['detail'])
        ->toBe(['label' => 'Mensaje', 'text' => $expectedMessage]);
})->with([
    'health check' => [MonitoringTargetType::HealthCheck, 'No se encontraron respaldos.'],
    'scheduled task' => [MonitoringTargetType::ScheduledTask, 'No backups found.'],
]);

it('starts with the start of the problem even without stored events', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    $entries = resolve(MonitoringIncidentTimeline::class)->entries($monitoringIncident);

    expect($entries)->toHaveCount(1)
        ->and($entries[0]['detail'])->toBeNull();
});

it('shows each notice that was sent at its place in time, without a message', function (): void {
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:04:00');
    MonitoringFactories::event()->for($monitoringIncident)->notified(MonitoringIncidentNotice::Opened)->createOne(['created_at' => CarbonImmutable::parse('2026-12-22 18:04:30')]);
    MonitoringFactories::event()->for($monitoringIncident)->notified(MonitoringIncidentNotice::Escalated)->createOne(['created_at' => CarbonImmutable::parse('2026-12-22 18:15:00')]);

    $entries = resolve(MonitoringIncidentTimeline::class)->entries($monitoringIncident);

    expect(array_column($entries, 'title'))->toBe([
        'The problem started',
        'The incident opened',
        'The opening notice was sent',
        'The Critical severity notice was sent',
    ])
        ->and($entries[2])->toMatchArray(['icon' => Heroicon::OutlinedEnvelope, 'tone' => 'gray', 'detail' => null, 'date' => 'Dec 22, 2026 18:04']);
});

it('shows a note with its author and its text as written', function (): void {
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:04:00');
    $user = createUserNamed('Ana López');
    MonitoringFactories::event()->for($monitoringIncident)->note($user, "Restarted Redis.\n<b>Check</b> the reports job.")->createOne(['created_at' => CarbonImmutable::parse('2026-12-22 18:20:00')]);

    $entries = resolve(MonitoringIncidentTimeline::class)->entries($monitoringIncident);

    expect($entries[2])->toMatchArray([
        'icon' => Heroicon::OutlinedPencilSquare,
        'tone' => 'info',
        'title' => 'Note by Ana López',
        'detail' => ['label' => 'Note', 'text' => "Restarted Redis.\n<b>Check</b> the reports job."],
    ]);
});

it('shows the resolution notice of an incident announced before notices were kept, at its place in time', function (): void {
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:04:00');
    $user = createUserNamed('Ana López');
    MonitoringFactories::event()->for($monitoringIncident)->doneBy($user, MonitoringIncidentEventType::Resolved)->createOne(['created_at' => CarbonImmutable::parse('2026-12-22 18:20:00')]);
    MonitoringFactories::event()->for($monitoringIncident)->note($user, 'Done.')->createOne(['created_at' => CarbonImmutable::parse('2026-12-22 18:25:00')]);
    $monitoringIncident->update(['resolution_notified_at' => CarbonImmutable::parse('2026-12-22 18:21:00')]);

    $entries = resolve(MonitoringIncidentTimeline::class)->entries($monitoringIncident);

    expect(array_column($entries, 'title'))->toBe([
        'The problem started',
        'The incident opened',
        'Ana López resolved it',
        'The resolution notice was sent',
        'Note by Ana López',
    ])
        ->and($entries[3])->toMatchArray(['key' => 'resolution-notice', 'date' => 'Dec 22, 2026 18:21']);
});

it('does not repeat the resolution notice when it was kept as an event', function (): void {
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:04:00');
    MonitoringFactories::event()->for($monitoringIncident)->notified(MonitoringIncidentNotice::Resolved)->createOne(['created_at' => CarbonImmutable::parse('2026-12-22 18:21:00')]);
    $monitoringIncident->update(['resolution_notified_at' => CarbonImmutable::parse('2026-12-22 18:21:00')]);

    $titles = array_column(resolve(MonitoringIncidentTimeline::class)->entries($monitoringIncident), 'title');

    expect(array_count_values($titles)['The resolution notice was sent'] ?? 0)->toBe(1);
});

it('shows no notice when none was sent', function (): void {
    $titles = array_column(resolve(MonitoringIncidentTimeline::class)->entries(incidentOpenedAt('2026-12-22 18:04:00')), 'title');

    expect($titles)->toBe(['The problem started', 'The incident opened']);
});
