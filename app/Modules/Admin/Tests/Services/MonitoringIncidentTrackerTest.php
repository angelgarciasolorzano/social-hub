<?php

declare(strict_types=1);

use App\Modules\Admin\Data\MonitoringStateData;
use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentKind;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringState;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringIncidentEvent;
use App\Modules\Admin\Services\MonitoringIncidentTracker;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
});

function redisState(MonitoringState $monitoringState, ?string $message = null, ?CarbonImmutable $since = null): MonitoringStateData
{
    return new MonitoringStateData(MonitoringTargetType::HealthCheck, 'Redis', $monitoringState, $message, $since);
}

function trackFailures(MonitoringStateData ...$states): void
{
    resolve(MonitoringIncidentTracker::class)->apply(array_values($states), MonitoringIncidentKind::Failure);
}

/**
 * The types of every stored timeline entry, oldest first.
 *
 * @return list<MonitoringIncidentEventType>
 */
function trackedEventTypes(): array
{
    return array_values(MonitoringIncidentEvent::query()->orderBy('id')->get()
        ->map(static fn (MonitoringIncidentEvent $monitoringIncidentEvent): MonitoringIncidentEventType => $monitoringIncidentEvent->type)
        ->all());
}

it('keeps one incident with its original start however many times the failure is seen', function (): void {
    $since = CarbonImmutable::parse('2026-12-16 11:58:00');

    foreach (range(1, 10) as $ignored) {
        trackFailures(redisState(MonitoringState::Failing, 'Redis is down.', $since));
        $this->travel(1)->minutes();
    }

    $monitoringIncident = MonitoringIncident::query()->sole();

    expect($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Open)
        ->and($monitoringIncident->kind)->toBe(MonitoringIncidentKind::Failure)
        ->and($monitoringIncident->severity)->toBe(MonitoringSeverity::Critical)
        ->and($monitoringIncident->message)->toBe('Redis is down.')
        ->and($monitoringIncident->opened_at->toDateTimeString())->toBe('2026-12-16 11:58:00')
        ->and(trackedEventTypes())->toBe([MonitoringIncidentEventType::Opened]);
});

it('gives a failure the severity an administrator chose for its target', function (): void {
    MonitoringFactories::target()->createOne(['severity' => MonitoringSeverity::Warning]);

    trackFailures(redisState(MonitoringState::Failing));

    expect(MonitoringIncident::query()->sole()->severity)->toBe(MonitoringSeverity::Warning);
});

it('goes up from a warning to a failure and resolves with its duration when it recovers', function (): void {
    trackFailures(redisState(MonitoringState::Warning, 'Redis is slow.', CarbonImmutable::parse('2026-12-16 11:55:00')));
    trackFailures(redisState(MonitoringState::Failing, 'Redis is down.', CarbonImmutable::parse('2026-12-16 11:55:00')));

    $monitoringIncident = MonitoringIncident::query()->sole();

    expect($monitoringIncident->severity)->toBe(MonitoringSeverity::Critical)
        ->and($monitoringIncident->message)->toBe('Redis is down.');

    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:05:00'));
    trackFailures(redisState(MonitoringState::Healthy));
    $monitoringIncident->refresh();

    expect($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Resolved)
        ->and($monitoringIncident->durationInSeconds())->toBe(600)
        ->and($monitoringIncident->recovered_at?->toDateTimeString())->toBe('2026-12-16 12:05:00')
        ->and($monitoringIncident->active_key)->toBeNull()
        ->and($monitoringIncident->resolution_notified_at)->toBeNull()
        ->and(trackedEventTypes())->toBe([
            MonitoringIncidentEventType::Opened,
            MonitoringIncidentEventType::Escalated,
            MonitoringIncidentEventType::Recovered,
        ]);
});

it('never goes down in severity while the problem lasts', function (): void {
    trackFailures(redisState(MonitoringState::Failing, 'Redis is down.'));
    trackFailures(redisState(MonitoringState::Warning, 'Redis is slow.'));

    $monitoringIncident = MonitoringIncident::query()->sole();

    expect($monitoringIncident->severity)->toBe(MonitoringSeverity::Critical)
        ->and($monitoringIncident->message)->toBe('Redis is slow.')
        ->and(trackedEventTypes())->toBe([MonitoringIncidentEventType::Opened]);
});

it('keeps the last message when a run reports none', function (): void {
    trackFailures(redisState(MonitoringState::Failing, 'Redis is down.'));
    trackFailures(redisState(MonitoringState::Failing));

    expect(MonitoringIncident::query()->sole()->message)->toBe('Redis is down.');
});

it('keeps an incident under review while it goes up in severity', function (): void {
    MonitoringFactories::incident()->acknowledged()->createOne(['severity' => MonitoringSeverity::Warning]);

    trackFailures(redisState(MonitoringState::Failing));

    $monitoringIncident = MonitoringIncident::query()->sole();

    expect($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Acknowledged)
        ->and($monitoringIncident->severity)->toBe(MonitoringSeverity::Critical);
});

it('opens nothing again for an incident resolved by hand until its target recovers', function (): void {
    $resolvedAt = CarbonImmutable::parse('2026-12-16 11:30:00');
    $monitoringIncident = MonitoringFactories::incident()->resolvedByHand()->createOne(['resolved_at' => $resolvedAt]);

    trackFailures(redisState(MonitoringState::Failing, 'Still down.'));
    $monitoringIncident->refresh();

    expect(MonitoringIncident::query()->count())->toBe(1)
        ->and($monitoringIncident->isStillFailing())->toBeTrue()
        ->and(trackedEventTypes())
        ->toBeEmpty();

    trackFailures(redisState(MonitoringState::Healthy));
    $monitoringIncident->refresh();

    expect($monitoringIncident->isStillFailing())->toBeFalse()
        ->and($monitoringIncident->resolved_at?->toDateTimeString())->toBe('2026-12-16 11:30:00')
        ->and($monitoringIncident->resolved_by_user_id)->not->toBeNull();

    trackFailures(redisState(MonitoringState::Failing));

    expect(MonitoringIncident::query()->unresolved()->count())->toBe(1)
        ->and(MonitoringIncident::query()->count())->toBe(2);
});

it('opens again an incident resolved by hand when its problem gets worse', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->acknowledged()->resolvedByHand()->createOne([
        'severity' => MonitoringSeverity::Warning,
        'notified_severity' => MonitoringSeverity::Warning,
        'resolution_notified_at' => CarbonImmutable::now(),
    ]);

    trackFailures(redisState(MonitoringState::Warning, 'Still slow.'));
    $monitoringIncident->refresh();

    expect($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Resolved);

    trackFailures(redisState(MonitoringState::Failing, 'Redis is down.'));
    $monitoringIncident->refresh();

    expect(MonitoringIncident::query()->count())->toBe(1)
        ->and($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Open)
        ->and($monitoringIncident->severity)->toBe(MonitoringSeverity::Critical)
        ->and($monitoringIncident->message)->toBe('Redis is down.')
        ->and($monitoringIncident->acknowledged_by_user_id)->toBeNull()
        ->and($monitoringIncident->resolved_at)->toBeNull()
        ->and($monitoringIncident->resolved_by_user_id)->toBeNull()
        ->and($monitoringIncident->notified_severity)->toBe(MonitoringSeverity::Warning)
        ->and($monitoringIncident->resolution_notified_at)->toBeNull()
        ->and(trackedEventTypes())->toBe([MonitoringIncidentEventType::Escalated]);
});

it('neither opens nor closes anything when the state is unknown', function (): void {
    trackFailures(redisState(MonitoringState::Unknown));

    expect(MonitoringIncident::query()->count())->toBe(0);

    trackFailures(redisState(MonitoringState::Failing));
    trackFailures(redisState(MonitoringState::Unknown));

    expect(MonitoringIncident::query()->sole()->status)->toBe(MonitoringIncidentStatus::Open);
});

it('opens one incident when another process opens the same one at the same time', function (): void {
    $hasOtherProcessOpened = false;

    // The other process opens it right after this one read that there was no active incident.
    DB::listen(static function (QueryExecuted $queryExecuted) use (&$hasOtherProcessOpened): void {
        if ($hasOtherProcessOpened || ! str_contains($queryExecuted->sql, 'monitoring_incidents')) {
            return;
        }

        $hasOtherProcessOpened = true;
        MonitoringFactories::incident()->createOne(['message' => 'Opened by the other process.']);
    });

    trackFailures(redisState(MonitoringState::Failing));

    expect(MonitoringIncident::query()->sole()->message)->toBe('Opened by the other process.')
        ->and(MonitoringIncidentEvent::query()->count())->toBe(0);
});

it('keeps the failures and the anomalies of a target apart', function (): void {
    MonitoringFactories::incident()->anomaly('jobs')->createOne();

    trackFailures(new MonitoringStateData(MonitoringTargetType::HealthCheck, 'DatabaseTableSize', MonitoringState::Healthy));

    expect(MonitoringIncident::query()->sole()->status)->toBe(MonitoringIncidentStatus::Open);

    resolve(MonitoringIncidentTracker::class)->apply([
        new MonitoringStateData(MonitoringTargetType::HealthCheck, 'DatabaseTableSize', MonitoringState::Healthy, subject: 'jobs'),
        new MonitoringStateData(MonitoringTargetType::HealthCheck, 'DatabaseTableSize', MonitoringState::Warning, subject: 'posts'),
    ], MonitoringIncidentKind::Anomaly);

    expect(MonitoringIncident::query()->unresolved()->pluck('subject')->all())->toBe(['posts']);
});

it('closes without a notice the incidents of a target that no longer exists', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'Redis')->createOne();
    $registeredIncident = MonitoringFactories::incident()->createOne();

    resolve(MonitoringIncidentTracker::class)->closeRemovedTargets([redisState(MonitoringState::Unknown)]);

    $monitoringIncident->refresh();
    $registeredIncident->refresh();

    expect($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Resolved)
        ->and($monitoringIncident->active_key)->toBeNull()
        ->and($monitoringIncident->resolution_notified_at)->not->toBeNull()
        ->and($registeredIncident->status)->toBe(MonitoringIncidentStatus::Open)
        ->and(trackedEventTypes())->toBe([MonitoringIncidentEventType::TargetRemoved]);
});
