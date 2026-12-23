<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Enums\ScheduledTaskRunSlotStatus;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Services\MonitoringIncidentTargetContext;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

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

/**
 * Each run mark as `date result` with a star when it fell while the incident lasted.
 *
 * @return list<string>
 */
function runMarks(MonitoringIncident $monitoringIncident): array
{
    $runs = resolve(MonitoringIncidentTargetContext::class)->runs($monitoringIncident) ?? [];

    return array_map(
        static fn (array $run): string => $run['date'].' '.$run['result']['label'].($run['duringIncident'] ? ' *' : ''),
        $runs,
    );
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

    expect($context['previous'])
        ->toBeEmpty()
        ->and($context['previousInWindow'])->toBe(0)
        ->and($context['silence'])->toBeNull();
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

it('gives a check its worst result of each hour from 6 hours before the start until it recovered', function (): void {
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-23 04:10:00');
    storeHealthHistoryRun('Redis', 'warning', [], '2026-12-23 10:15:00');
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-23 10:40:00');
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-23 11:20:00');
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-23 13:20:00');
    $monitoringIncident = MonitoringFactories::incident()->resolved()->createOne([
        'opened_at' => CarbonImmutable::parse('2026-12-23 10:30:00'),
        'resolved_at' => CarbonImmutable::parse('2026-12-23 11:50:00'),
        'recovered_at' => CarbonImmutable::parse('2026-12-23 11:50:00'),
    ]);

    expect(runMarks($monitoringIncident))->toBe([
        'Dec 23, 2026 04:00 Healthy',
        'Dec 23, 2026 05:00 No data',
        'Dec 23, 2026 06:00 No data',
        'Dec 23, 2026 07:00 No data',
        'Dec 23, 2026 08:00 No data',
        'Dec 23, 2026 09:00 No data',
        'Dec 23, 2026 10:00 Failed *',
        'Dec 23, 2026 11:00 Failed *',
    ])
        ->and(resolve(MonitoringIncidentTargetContext::class)->runs($monitoringIncident)[6]['details'] ?? null)
        ->toBe(['Warning: 1', 'Failed: 1']);
});

it('keeps at most 24 marks of a long incident, the closest to its start and to its end', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne(['opened_at' => CarbonImmutable::parse('2026-12-21 08:30:00')]);

    $marks = runMarks($monitoringIncident);

    expect($marks)->toHaveCount(24)
        ->and($marks[0])->toBe('Dec 21, 2026 02:00 No data')
        ->and($marks[11])->toBe('Dec 21, 2026 13:00 No data *')
        ->and($marks[12])->toBe('Dec 23, 2026 01:00 No data *')
        ->and($marks[23])->toBe('Dec 23, 2026 12:00 No data *');
});

it('gives a task its due runs with what happened to each one', function (): void {
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => 'reports:send',
        'type' => 'command',
        'cron_expression' => '0 * * * *',
        'grace_time_in_minutes' => 5,
        'created_at' => now()->subMonths(2),
    ])->save();

    foreach ([['starting', '08:00:10'], ['finished', '08:01:00'], ['starting', '09:00:10'], ['failed', '09:00:40'], ['starting', '11:00:10'], ['finished', '11:01:00']] as [$type, $time]) {
        MonitoredScheduledTaskLogItem::query()->create([
            'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
            'type' => $type,
            'meta' => [],
            'created_at' => CarbonImmutable::parse('2026-12-23 '.$time),
        ]);
    }

    $monitoringIncident = MonitoringFactories::incident()->forTarget(MonitoringTargetType::ScheduledTask, 'reports:send')->resolved()->createOne([
        'opened_at' => CarbonImmutable::parse('2026-12-23 09:00:00'),
        'resolved_at' => CarbonImmutable::parse('2026-12-23 11:01:00'),
        'recovered_at' => CarbonImmutable::parse('2026-12-23 11:01:00'),
    ]);

    $marks = runMarks($monitoringIncident);

    expect($marks)->toHaveCount(9)
        ->and($marks[0])->toStartWith('Dec 23, 2026 03:00')
        ->and(\array_slice($marks, -4))->toBe([
            'Dec 23, 2026 08:00 '.ScheduledTaskRunSlotStatus::Finished->label(),
            'Dec 23, 2026 09:00 '.ScheduledTaskRunSlotStatus::Failed->label().' *',
            'Dec 23, 2026 10:00 '.ScheduledTaskRunSlotStatus::Missed->label().' *',
            'Dec 23, 2026 11:00 '.ScheduledTaskRunSlotStatus::Finished->label().' *',
        ]);
});

it('has no runs for a check or a task that is no longer registered', function (MonitoringTargetType $monitoringTargetType): void {
    $monitoringIncident = MonitoringFactories::incident()->forTarget($monitoringTargetType, 'Retired')->createOne();

    expect(resolve(MonitoringIncidentTargetContext::class)->for($monitoringIncident)['runs'])->toBeNull();
})->with([MonitoringTargetType::HealthCheck, MonitoringTargetType::ScheduledTask]);
