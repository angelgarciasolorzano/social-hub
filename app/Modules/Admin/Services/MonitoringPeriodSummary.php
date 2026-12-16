<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Checks\DatabaseBackupsCheck;
use App\Modules\Admin\Data\MonitoringPeriodSummaryData;
use App\Modules\Admin\Models\MonitoringIncident;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

/**
 * Gathers what the monitoring stored between two days for the weekly digest and the system report. It runs no check
 * and reads no backup disk: everything comes from the stored history.
 *
 * @phpstan-import-type TrendPoint from HealthCheckTrends
 */
final readonly class MonitoringPeriodSummary
{
    private const string DATABASE_SIZE_CHECK = 'DatabaseSize';

    private const string DATABASE_SIZE_MEASUREMENT = 'database_size';

    private const string BACKUPS_CHECK = 'Backups';

    public function __construct(
        private HealthCheckAvailability $healthCheckAvailability,
        private HealthCheckHistory $healthCheckHistory,
        private HealthCheckTrends $healthCheckTrends,
    ) {}

    /**
     * The summary from the start of the first day to the end of the last one.
     */
    public function between(CarbonImmutable $firstDay, CarbonImmutable $lastDay): MonitoringPeriodSummaryData
    {
        $startsAt = $firstDay->startOfDay();
        $endsBefore = $lastDay->addDay()->startOfDay();

        return new MonitoringPeriodSummaryData(
            firstDay: $startsAt,
            lastDay: $lastDay->startOfDay(),
            healthCheckAvailability: $this->healthCheckAvailability->percentages($firstDay, $lastDay),
            incidents: $this->incidents($firstDay, $lastDay),
            taskFailures: $this->taskFailures($startsAt, $endsBefore),
            databaseSizes: $this->databaseSizes($startsAt, $endsBefore),
            newestBackupAt: $this->newestBackupAt(),
        );
    }

    /**
     * The incidents that were unresolved at some moment between the two days, both included, newest first. The ones
     * opened before count too.
     *
     * @return list<MonitoringIncident>
     */
    public function incidents(CarbonImmutable $firstDay, CarbonImmutable $lastDay): array
    {
        $startsAt = $firstDay->startOfDay();
        $endsBefore = $lastDay->addDay()->startOfDay();

        return array_values(MonitoringIncident::query()
            ->where('opened_at', '<', $endsBefore)
            ->where(static function (Builder $builder) use ($startsAt): void {
                $builder->whereNull('resolved_at')->orWhere('resolved_at', '>=', $startsAt);
            })
            ->latest('opened_at')
            ->orderByDesc('id')
            ->get()
            ->all());
    }

    /**
     * How many times each task failed, the one that failed most first. The task history keeps 30 days, so a longer
     * period only counts the failures of those.
     *
     * @return array<string, int>
     */
    private function taskFailures(CarbonImmutable $startsAt, CarbonImmutable $endsBefore): array
    {
        /** @var array<int, int|string> $failuresByTaskId */
        $failuresByTaskId = MonitoredScheduledTaskLogItem::query()
            ->where('type', MonitoredScheduledTaskLogItem::TYPE_FAILED)
            ->where('created_at', '>=', $startsAt)
            ->where('created_at', '<', $endsBefore)
            ->toBase()
            ->selectRaw('monitored_scheduled_task_id, COUNT(*) as failures')
            ->groupBy('monitored_scheduled_task_id')
            ->pluck('failures', 'monitored_scheduled_task_id')
            ->all();

        $taskFailures = [];

        foreach (MonitoredScheduledTask::query()->whereIn('id', array_keys($failuresByTaskId))->orderBy('name')->get() as $monitoredScheduledTask) {
            $taskFailures[$monitoredScheduledTask->name] = (int) $failuresByTaskId[$monitoredScheduledTask->id];
        }

        arsort($taskFailures);

        return $taskFailures;
    }

    /**
     * The size of the database over the period. The trends count their days back from today, so they are asked from
     * the first day on and what came after the last one is left out.
     *
     * @return list<TrendPoint>
     */
    private function databaseSizes(CarbonImmutable $startsAt, CarbonImmutable $endsBefore): array
    {
        $days = (int) $startsAt->diffInDays(CarbonImmutable::today(), absolute: true) + 1;
        $points = $this->healthCheckTrends->series(self::DATABASE_SIZE_CHECK, $days)[self::DATABASE_SIZE_MEASUREMENT] ?? [];

        return array_values(array_filter(
            $points,
            static fn (array $point): bool => $point['at']->greaterThanOrEqualTo($startsAt) && $point['at']->lessThan($endsBefore),
        ));
    }

    /**
     * When the newest backup was made, as the latest run of the backups check stored it. Null when that run found no
     * backup or could not read the disk.
     */
    private function newestBackupAt(): ?CarbonImmutable
    {
        $newestBackupAt = $this->healthCheckHistory->latest(self::BACKUPS_CHECK)?->meta[DatabaseBackupsCheck::NEWEST_BACKUP_AT_META_KEY] ?? null;

        return \is_string($newestBackupAt) ? CarbonImmutable::parse($newestBackupAt) : null;
    }
}
