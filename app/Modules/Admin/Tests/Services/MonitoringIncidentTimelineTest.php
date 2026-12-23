<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentNotice;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Services\MonitoringIncidentPeople;
use App\Modules\Admin\Services\MonitoringIncidentTimeline;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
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
        'titleParts' => ['before' => 'Note by ', 'after' => ''],
        'detail' => ['label' => 'Note', 'text' => "Restarted Redis.\n<b>Check</b> the reports job."],
    ])
        ->and($entries[2]['person'])->toBe(MonitoringIncidentPeople::of($user));
});

it('gives the person and the title around their name of what an administrator did, and nothing of the rest', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    AdminFilamentTestContext::actingAsAdminWithRoles($testCase, AdminRole::Admin, AdminRole::AdminMonitoringReader, AdminRole::AdminUsersReader);
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:04:00');
    $user = createUserNamed('Ana López');
    $deletedUser = createUser();
    MonitoringFactories::event()->for($monitoringIncident)->createOne(['type' => MonitoringIncidentEventType::Acknowledged, 'user_id' => $user->id]);
    MonitoringFactories::event()->for($monitoringIncident)->createOne(['type' => MonitoringIncidentEventType::Resolved, 'user_id' => $deletedUser->id]);
    $deletedUser->delete();

    $entries = resolve(MonitoringIncidentTimeline::class)->entries($monitoringIncident->refresh());

    expect($entries[2]['titleParts'])->toBe(['before' => '', 'after' => ' started reviewing it'])
        ->and($entries[2]['person']['url'] ?? null)->toBe(UserResource::getUrl('view', ['record' => $user]))
        ->and($entries[3]['title'])->toBe('A deleted account resolved it')
        ->and($entries[3]['person'])->toBeNull()
        ->and(array_column([$entries[0], $entries[1]], 'person'))->toBe([null, null]);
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

it('says the kind, the day and how long after the entry before each entry came', function (): void {
    $user = createUserNamed('Ana López');
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:07:00');
    MonitoringFactories::event()->for($monitoringIncident)->notified(MonitoringIncidentNotice::Opened)->createOne(['created_at' => CarbonImmutable::parse('2026-12-22 18:07:20')]);
    MonitoringFactories::event()->for($monitoringIncident)->note($user, 'Restarted Redis.')->createOne(['created_at' => CarbonImmutable::parse('2026-12-22 18:25:00')]);

    $entries = resolve(MonitoringIncidentTimeline::class)->entries($monitoringIncident);

    expect(array_map(static fn (array $entry): array => [$entry['kind'], $entry['day'], $entry['time'], $entry['sincePrevious']], $entries))->toBe([
        ['change', '2026-12-22', '18:04', null],
        ['change', '2026-12-22', '18:07', null],
        ['notice', '2026-12-22', '18:07', null],
        ['note', '2026-12-22', '18:25', '17 minutes 40 seconds later'],
    ])
        ->and($entries[0]['dayLabel'])->toBe('December 22, 2026');
});

it('starts a new day at midnight in the timezone of the panel', function (): void {
    config()->set('app.timezone', 'America/Mexico_City');
    $monitoringIncident = MonitoringFactories::incident()->createOne(['opened_at' => CarbonImmutable::parse('2026-12-22 05:30:00', 'UTC')]);
    MonitoringFactories::event()->for($monitoringIncident)->createOne(['created_at' => CarbonImmutable::parse('2026-12-22 06:30:00', 'UTC')]);

    $entries = resolve(MonitoringIncidentTimeline::class)->entries($monitoringIncident);

    expect(array_column($entries, 'day'))->toBe(['2026-12-21', '2026-12-22'])
        ->and(array_column($entries, 'time'))->toBe(['23:30', '00:30']);
});

it('gives the phases of an incident taken and resolved by hand, with how long each one took', function (): void {
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:07:00');
    $monitoringIncident->update([
        'status' => MonitoringIncidentStatus::Resolved,
        'acknowledged_at' => CarbonImmutable::parse('2026-12-22 18:17:00'),
        'resolved_at' => CarbonImmutable::parse('2026-12-22 18:27:00'),
        'resolved_by_user_id' => createUser()->id,
    ]);

    $phases = resolve(MonitoringIncidentTimeline::class)->phases($monitoringIncident->refresh());

    expect(array_map(static fn (array $phase): array => [$phase['key'], $phase['label'], $phase['date'], $phase['sincePrevious'], $phase['isPending']], $phases))->toBe([
        ['started', 'Started', 'Dec 22, 2026 18:04', null, false],
        ['opened', 'Opened', 'Dec 22, 2026 18:07', '3 minutes later', false],
        ['acknowledged', 'Taken', 'Dec 22, 2026 18:17', '10 minutes later', false],
        ['resolved', 'Resolved', 'Dec 22, 2026 18:27', '10 minutes later', false],
    ]);
});

it('leaves pending the phases of an open incident, and ends with the recovery of one that recovered on its own', function (): void {
    $monitoringIncidentTimeline = resolve(MonitoringIncidentTimeline::class);
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:07:00');
    $recoveredIncident = MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->resolved()->createOne([
        'opened_at' => CarbonImmutable::parse('2026-12-22 18:00:00'),
    ]);

    expect(array_column($monitoringIncidentTimeline->phases($monitoringIncident), 'isPending', 'key'))->toBe(['started' => false, 'opened' => false, 'acknowledged' => true, 'resolved' => true])
        ->and(array_column($monitoringIncidentTimeline->phases($recoveredIncident), 'isPending', 'key'))->toBe(['started' => false, 'opened' => false, 'acknowledged' => true, 'recovered' => false])
        ->and($monitoringIncidentTimeline->phases($recoveredIncident)[3]['sincePrevious'])->toBe('30 minutes later');
});

it('sums up the response times and the activity of the team', function (): void {
    $user = createUserNamed('Ana López');
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:07:00');
    $monitoringIncident->update(['status' => MonitoringIncidentStatus::Acknowledged, 'acknowledged_at' => CarbonImmutable::parse('2026-12-22 18:17:00'), 'acknowledged_by_user_id' => $user->id]);
    MonitoringFactories::event()->for($monitoringIncident)->notified(MonitoringIncidentNotice::Opened)->createOne();
    MonitoringFactories::event()->for($monitoringIncident)->notified(MonitoringIncidentNotice::Acknowledged)->createOne();
    MonitoringFactories::event()->for($monitoringIncident)->note($user, 'Looking into it.')->createOne();

    $summary = resolve(MonitoringIncidentTimeline::class)->summary($monitoringIncident->refresh());

    expect(array_map(static fn (array $row): string => $row['label'].': '.$row['value'], [...$summary['response'], ...$summary['activity']]))->toBe([
        'Until it opened: 3 minutes',
        'Until someone took it: 13 minutes',
        'Until it was resolved: Still in review',
        'Notes: 1',
        'Notices sent: 2',
    ])
        ->and($summary['people'])->toBe([
            ['role' => 'reviewing', 'label' => 'Reviewing it · 18:17', 'person' => MonitoringIncidentPeople::of($user)],
        ])
        ->and($summary['notes'])->toBe(1)
        ->and($summary['notices'])->toBe(2);
});

it('gives one row per step someone took, even when the same person took both, and none for a recovery', function (): void {
    $user = createUserNamed('Ana López');
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:07:00');
    $monitoringIncident->update([
        'status' => MonitoringIncidentStatus::Resolved,
        'active_key' => null,
        'acknowledged_at' => CarbonImmutable::parse('2026-12-22 18:17:00'),
        'acknowledged_by_user_id' => $user->id,
        'resolved_at' => CarbonImmutable::parse('2026-12-22 18:25:00'),
        'resolved_by_user_id' => $user->id,
    ]);
    $recoveredIncident = incidentOpenedAt('2026-12-22 18:07:00');
    $recoveredIncident->update([
        'status' => MonitoringIncidentStatus::Resolved,
        'active_key' => null,
        'acknowledged_at' => CarbonImmutable::parse('2026-12-22 18:17:00'),
        'acknowledged_by_user_id' => $user->id,
        'resolved_at' => CarbonImmutable::parse('2026-12-22 18:30:00'),
        'recovered_at' => CarbonImmutable::parse('2026-12-22 18:30:00'),
    ]);
    $monitoringIncidentTimeline = resolve(MonitoringIncidentTimeline::class);

    expect(array_column($monitoringIncidentTimeline->summary($monitoringIncident->refresh())['people'], 'label'))->toBe(['Reviewed it · 18:17', 'Resolved it · 18:25'])
        ->and(array_column($monitoringIncidentTimeline->summary($recoveredIncident->refresh())['people'], 'label'))->toBe(['Reviewed it · 18:17'])
        ->and($monitoringIncidentTimeline->summary(incidentOpenedAt('2026-12-22 18:07:00'))['people'])
        ->toBeEmpty();
});

it('sums up zero notes and notices, and a reviewer whose account was deleted', function (): void {
    $user = createUser();
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:07:00');
    $monitoringIncident->update(['status' => MonitoringIncidentStatus::Acknowledged, 'acknowledged_at' => CarbonImmutable::parse('2026-12-22 18:17:00'), 'acknowledged_by_user_id' => $user->id]);

    $user->delete();

    $summary = resolve(MonitoringIncidentTimeline::class)->summary($monitoringIncident->refresh());

    expect(array_column($summary['activity'], 'value'))->toBe(['0', '0'])
        ->and(array_column($summary['activity'], 'isMissing'))->toBe([true, true])
        ->and(array_column(array_column($summary['people'], 'person'), 'name'))->toBe(['A deleted account'])
        ->and($summary['notes'])->toBe(0)
        ->and($summary['notices'])->toBe(0);
});

it('reads the events of the incident only once for the entries, phases and summary', function (): void {
    $monitoringIncident = incidentOpenedAt('2026-12-22 18:07:00');
    $monitoringIncidentTimeline = resolve(MonitoringIncidentTimeline::class);

    DB::enableQueryLog();
    $monitoringIncidentTimeline->entries($monitoringIncident);
    $monitoringIncidentTimeline->phases($monitoringIncident);
    $monitoringIncidentTimeline->summary($monitoringIncident);

    expect(collect(DB::getQueryLog())->filter(static fn (array $query): bool => str_contains($query['query'], 'monitoring_incident_events'))->count())->toBe(1);
});
