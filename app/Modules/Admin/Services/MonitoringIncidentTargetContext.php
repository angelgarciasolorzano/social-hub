<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\ScheduledTaskRunSlotData;
use App\Modules\Admin\Enums\HealthCheckStatus;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringTarget;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

/**
 * What the detail of an incident shows about its target besides the incident itself: its last incidents before this
 * one, how many it had in the last days, and whether its notices are silenced now. A target is its type, its key and
 * its subject, so the anomaly of one table is not mixed with another's. It also gives the target's runs around the
 * incident in the shape of `<x-admin::monitoring.run-strip>`, each saying whether it fell while the incident lasted: a
 * check's worst result of each hour from HOURS_BEFORE hours before the problem started until it recovered (or now), and
 * a task's due runs over the same time. At most MAX_RUNS marks are kept, half the closest to the start and half the
 * closest to the end. A target that is no longer registered has no runs (null). It only reads.
 *
 * @phpstan-type TargetSilence array{until: CarbonImmutable, reason: string|null, silencedBy: string}
 * @phpstan-type RunMark array{date: string, result: array{label: string, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'}, details: list<string>, duringIncident: bool}
 * @phpstan-type TargetContext array{previous: list<MonitoringIncident>, previousInWindow: int, silence: TargetSilence|null, runs: list<RunMark>|null}
 */
final readonly class MonitoringIncidentTargetContext
{
    /**
     * How many hours before the start of the problem the runs begin.
     */
    public const int HOURS_BEFORE = 6;

    /**
     * The most marks the runs keep.
     */
    public const int MAX_RUNS = 24;

    /**
     * How many earlier incidents the detail lists.
     */
    public const int PREVIOUS_LIMIT = 5;

    /**
     * The days whose earlier incidents are counted.
     */
    public const int PREVIOUS_WINDOW_DAYS = 30;

    public function __construct(
        private HealthCheckHistory $healthCheckHistory,
        private ScheduledTaskMonitor $scheduledTaskMonitor,
        private ScheduledTaskRunSlots $scheduledTaskRunSlots,
    ) {}

    /**
     * @return TargetContext
     */
    public function for(MonitoringIncident $monitoringIncident): array
    {
        $previous = $this->earlierIncidents($monitoringIncident)
            ->latest('opened_at')
            ->orderByDesc('id')
            ->limit(self::PREVIOUS_LIMIT)
            ->get()
            ->all();

        return [
            'previous' => array_values($previous),
            'previousInWindow' => $this->earlierIncidents($monitoringIncident)
                ->where('opened_at', '>=', CarbonImmutable::now()->subDays(self::PREVIOUS_WINDOW_DAYS))
                ->count(),
            'silence' => $this->silence($monitoringIncident),
            'runs' => $this->runs($monitoringIncident),
        ];
    }

    /**
     * The runs of the target around the incident, or null when the target is no longer registered.
     *
     * @return list<RunMark>|null
     */
    public function runs(MonitoringIncident $monitoringIncident): ?array
    {
        $endedAt = $monitoringIncident->recovered_at ?? $monitoringIncident->resolved_at ?? CarbonImmutable::now();

        if ($monitoringIncident->target_type === MonitoringTargetType::HealthCheck) {
            return ViewHealthCheck::isRegisteredCheck($monitoringIncident->target_key)
                ? $this->healthCheckRuns($monitoringIncident, $endedAt)
                : null;
        }

        $monitoredScheduledTask = MonitoredScheduledTask::query()->where('name', $monitoringIncident->target_key)->first();

        return $monitoredScheduledTask instanceof MonitoredScheduledTask
            ? $this->scheduledTaskRuns($monitoringIncident, $monitoredScheduledTask, $endedAt)
            : null;
    }

    /**
     * One mark per hour with the check's worst result in it, or no data when it did not run.
     *
     * @return list<RunMark>
     */
    private function healthCheckRuns(MonitoringIncident $monitoringIncident, CarbonImmutable $endedAt): array
    {
        $incidentStartHour = $monitoringIncident->opened_at->startOfHour();
        $incidentEndHour = $endedAt->startOfHour();
        $hours = [];

        for ($hour = $incidentStartHour->subHours(self::HOURS_BEFORE); $hour->lessThanOrEqualTo($incidentEndHour); $hour = $hour->addHour()) {
            $hours[] = $hour;
        }

        $statusCounts = [];

        foreach ($this->groupsClosestToEnds($hours) as $group) {
            if ($group === []) {
                continue;
            }

            $statusCounts += $this->healthCheckHistory->statusCountsByHour(
                $monitoringIncident->target_key,
                $group[0],
                array_last($group)->endOfHour(),
            );
        }

        $dateFormat = TranslatedText::of('admin/incidents.date_format');

        return array_map(function (CarbonImmutable $hour) use ($statusCounts, $dateFormat, $incidentStartHour, $incidentEndHour): array {
            $countsOfHour = $statusCounts[$hour->format('Y-m-d H:00')] ?? [];
            $healthCheckStatus = $this->worstStatus(array_keys($countsOfHour));
            $details = [];

            foreach ($countsOfHour as $storedStatus => $count) {
                $details[] = HealthCheckStatus::fromStored($storedStatus)->label().': '.$count;
            }

            return [
                'date' => $hour->translatedFormat($dateFormat),
                'result' => ['label' => $healthCheckStatus->label(), 'icon' => $healthCheckStatus->icon(), 'tone' => $healthCheckStatus->tone()],
                'details' => $details,
                'duringIncident' => $hour->betweenIncluded($incidentStartHour, $incidentEndHour),
            ];
        }, array_merge(...$this->groupsClosestToEnds($hours)));
    }

    /**
     * One mark per time the task was due, with what happened to it.
     *
     * @return list<RunMark>
     */
    private function scheduledTaskRuns(MonitoringIncident $monitoringIncident, MonitoredScheduledTask $monitoredScheduledTask, CarbonImmutable $endedAt): array
    {
        $from = $monitoringIncident->opened_at->subHours(self::HOURS_BEFORE);
        $half = intdiv(self::MAX_RUNS, 2);
        $firstDueTimes = array_values(array_filter(
            $this->scheduledTaskMonitor->dueTimesFrom($monitoredScheduledTask, $from, $half),
            static fn (CarbonImmutable $dueAt): bool => $dueAt->lessThanOrEqualTo($endedAt),
        ));
        $lastDueTimes = [];

        foreach ($this->scheduledTaskMonitor->dueTimesSince($monitoredScheduledTask, $from->max($endedAt->subDay())) as $dueAt) {
            if ($dueAt->greaterThan($endedAt)) {
                break;
            }

            $lastDueTimes[] = $dueAt;

            if (\count($lastDueTimes) > $half) {
                array_shift($lastDueTimes);
            }
        }

        $dueTimes = [];

        foreach ([...$firstDueTimes, ...$lastDueTimes] as $dueAt) {
            $dueTimes[$dueAt->getTimestamp()] = $dueAt;
        }

        ksort($dueTimes);
        $dueTimes = array_values($dueTimes);

        if ($dueTimes === []) {
            return [];
        }

        $slots = $this->scheduledTaskRunSlots->compare(
            $monitoredScheduledTask,
            $dueTimes,
            $this->logItems($monitoredScheduledTask, [$firstDueTimes, $lastDueTimes === [] ? $firstDueTimes : $lastDueTimes]),
        );
        $dateFormat = TranslatedText::of('admin/incidents.date_format');
        $incidentStartedAt = $monitoringIncident->opened_at;

        return array_map(static function (ScheduledTaskRunSlotData $scheduledTaskRunSlotData) use ($dateFormat, $incidentStartedAt, $endedAt): array {
            $dueAt = CarbonImmutable::parse($scheduledTaskRunSlotData->dueAt);
            $status = $scheduledTaskRunSlotData->status;

            return [
                'date' => $dueAt->translatedFormat($dateFormat),
                'result' => ['label' => $status->label(), 'icon' => $status->icon(), 'tone' => $status->tone()],
                'details' => $scheduledTaskRunSlotData->failureMessage === null ? [] : [$scheduledTaskRunSlotData->failureMessage],
                'duringIncident' => $dueAt->betweenIncluded($incidentStartedAt, $endedAt),
            ];
        }, $slots);
    }

    /**
     * The task's log items from each group of due times until a day after its last one, ordered by id as
     * `ScheduledTaskRunSlots::compare()` expects. The gap between the groups is not read.
     *
     * @param  list<list<CarbonImmutable>>  $dueTimeGroups
     * @return Collection<int, MonitoredScheduledTaskLogItem>
     */
    private function logItems(MonitoredScheduledTask $monitoredScheduledTask, array $dueTimeGroups): Collection
    {
        return MonitoredScheduledTaskLogItem::query()
            ->select(['id', 'type', 'meta', 'created_at'])
            ->where('monitored_scheduled_task_id', $monitoredScheduledTask->id)
            ->where(static function (Builder $builder) use ($dueTimeGroups): void {
                foreach ($dueTimeGroups as $dueTimeGroup) {
                    if ($dueTimeGroup !== []) {
                        $builder->orWhereBetween('created_at', [$dueTimeGroup[0], array_last($dueTimeGroup)->addDay()]);
                    }
                }
            })
            ->orderBy('id')
            ->get();
    }

    /**
     * The hours in one group when they fit in MAX_RUNS, or the first and the last half of them in two groups.
     *
     * @param  list<CarbonImmutable>  $hours
     * @return list<list<CarbonImmutable>>
     */
    private function groupsClosestToEnds(array $hours): array
    {
        if (\count($hours) <= self::MAX_RUNS) {
            return [$hours];
        }

        $half = intdiv(self::MAX_RUNS, 2);

        return [\array_slice($hours, 0, $half), \array_slice($hours, -$half)];
    }

    /**
     * The most serious of the given stored statuses, or no data without any.
     *
     * @param  list<string>  $storedStatuses
     */
    private function worstStatus(array $storedStatuses): HealthCheckStatus
    {
        $worst = HealthCheckStatus::NoData;
        $hasStatus = false;

        foreach ($storedStatuses as $storedStatus) {
            $healthCheckStatus = HealthCheckStatus::fromStored($storedStatus);

            if (! $hasStatus || $healthCheckStatus->severity() > $worst->severity()) {
                $worst = $healthCheckStatus;
                $hasStatus = true;
            }
        }

        return $worst;
    }

    /**
     * The incidents of the same target that started before this one, or in the same second and were stored before it.
     *
     * @return Builder<MonitoringIncident>
     */
    private function earlierIncidents(MonitoringIncident $monitoringIncident): Builder
    {
        return MonitoringIncident::query()
            ->where('target_type', $monitoringIncident->target_type)
            ->where('target_key', $monitoringIncident->target_key)
            ->where(static function (Builder $builder) use ($monitoringIncident): void {
                if ($monitoringIncident->subject === null) {
                    $builder->whereNull('subject');
                } else {
                    $builder->where('subject', $monitoringIncident->subject);
                }
            })
            ->whereKeyNot($monitoringIncident->getKey())
            ->where(static function (Builder $builder) use ($monitoringIncident): void {
                $builder
                    ->where('opened_at', '<', $monitoringIncident->opened_at)
                    ->orWhere(static function (Builder $builder) use ($monitoringIncident): void {
                        $builder->where('opened_at', $monitoringIncident->opened_at)->where('id', '<', $monitoringIncident->getKey());
                    });
            });
    }

    /**
     * Until when the target's notices are silenced, why and by whom, or null when they are not silenced now.
     *
     * @return TargetSilence|null
     */
    private function silence(MonitoringIncident $monitoringIncident): ?array
    {
        $monitoringTarget = MonitoringTarget::query()
            ->with('silencedBy')
            ->where('target_type', $monitoringIncident->target_type)
            ->where('target_key', $monitoringIncident->target_key)
            ->first();

        if (! $monitoringTarget instanceof MonitoringTarget || ! $monitoringTarget->isSilenced() || $monitoringTarget->silenced_until === null) {
            return null;
        }

        return [
            'until' => $monitoringTarget->silenced_until,
            'reason' => $monitoringTarget->silence_reason,
            'silencedBy' => $monitoringTarget->silencedBy->name ?? TranslatedText::of('admin/common.deleted_user'),
        ];
    }
}
