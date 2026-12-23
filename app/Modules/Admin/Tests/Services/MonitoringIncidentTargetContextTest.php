<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Services\MonitoringIncidentTargetContext;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-23 12:00:00'));
});

/**
 * A resolved incident of the Redis check that started the given number of days ago.
 */
function redisIncidentFrom(int $daysAgo): MonitoringIncident
{
    return MonitoringFactories::incident()->resolved()->createOne(['opened_at' => now()->subDays($daysAgo)]);
}

/**
 * @param  list<MonitoringIncident>  $monitoringIncidents
 * @return list<int>
 */
function incidentIds(array $monitoringIncidents): array
{
    return array_map(static fn (MonitoringIncident $monitoringIncident): int => $monitoringIncident->id, $monitoringIncidents);
}

it('lists the last earlier incidents of the same target, newest first, and counts the ones of 30 days', function (): void {
    $oldest = redisIncidentFrom(60);
    $earlierIncidents = array_map(redisIncidentFrom(...), [20, 9, 7, 5, 3, 2]);
    $monitoringIncident = MonitoringFactories::incident()->createOne();
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->resolved()->createOne(['opened_at' => now()->subDay()]);
    MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'Redis')->resolved()->createOne(['opened_at' => now()->subDay()]);

    $context = resolve(MonitoringIncidentTargetContext::class)->for($monitoringIncident);

    expect(incidentIds($context['previous']))->toBe(incidentIds(array_reverse(array_slice($earlierIncidents, 1))))
        ->and($context['previous'])->not->toContain($oldest)
        ->and($context['previousInWindow'])->toBe(6);
});

it('leaves out the incidents that came after this one', function (): void {
    $earlier = redisIncidentFrom(5);
    $monitoringIncident = MonitoringFactories::incident()->resolved()->createOne(['opened_at' => now()->subDays(3)]);
    redisIncidentFrom(1);

    expect(incidentIds(resolve(MonitoringIncidentTargetContext::class)->for($monitoringIncident)['previous']))->toBe([$earlier->id]);
});

it('keeps the anomalies of each table apart', function (): void {
    $sameTable = MonitoringFactories::incident()->anomaly('activity_log')->resolved()->createOne(['opened_at' => now()->subDays(2)]);
    MonitoringFactories::incident()->anomaly('media')->resolved()->createOne(['opened_at' => now()->subDays(2)]);
    $monitoringIncident = MonitoringFactories::incident()->anomaly('activity_log')->createOne();

    expect(incidentIds(resolve(MonitoringIncidentTargetContext::class)->for($monitoringIncident)['previous']))->toBe([$sameTable->id]);
});

it('has no earlier incidents and no silence for a target that never failed before', function (): void {
    $context = resolve(MonitoringIncidentTargetContext::class)->for(MonitoringFactories::incident()->createOne());

    expect($context)->toBe(['previous' => [], 'previousInWindow' => 0, 'silence' => null]);
});

it('says until when the target is silenced, why and by whom', function (): void {
    $user = createUserNamed('Ana López');
    MonitoringFactories::target()->silenced(CarbonImmutable::parse('2026-12-23 18:00:00'))->createOne(['silenced_by_user_id' => $user->id]);

    $silence = resolve(MonitoringIncidentTargetContext::class)->for(MonitoringFactories::incident()->createOne())['silence'];

    expect($silence)->not->toBeNull();
    assert($silence !== null);

    expect($silence['until']->toDateTimeString())->toBe('2026-12-23 18:00:00')
        ->and($silence['reason'])->toBe('Planned maintenance')
        ->and($silence['silencedBy'])->toBe('Ana López');
});

it('says a deleted user silenced it once the account is gone', function (): void {
    $user = createUserNamed('Ana López');
    MonitoringFactories::target()->silenced()->createOne(['silenced_by_user_id' => $user->id]);
    $user->forceDelete();

    expect(resolve(MonitoringIncidentTargetContext::class)->for(MonitoringFactories::incident()->createOne())['silence']['silencedBy'] ?? null)
        ->toBe('Deleted user');
});

it('counts a silence that already ended as no silence', function (): void {
    MonitoringFactories::target()->silenced(CarbonImmutable::parse('2026-12-23 11:00:00'))->createOne();

    expect(resolve(MonitoringIncidentTargetContext::class)->for(MonitoringFactories::incident()->createOne())['silence'])->toBeNull();
});
