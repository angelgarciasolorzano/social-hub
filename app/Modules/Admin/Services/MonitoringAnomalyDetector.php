<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\MonitoringStateData;
use App\Modules\Admin\Enums\MonitoringState;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

/**
 * Finds what still works but behaves unlike before: a scheduled task much slower than usual and a table that grows
 * much faster than the week before. The limits are in `module.admin_monitoring.incidents.anomalies`. An anomaly is
 * a warning, and without enough data to compare with the state is unknown.
 */
final readonly class MonitoringAnomalyDetector
{
    /**
     * The days of runs a task's usual duration is read from: the ones its history keeps.
     */
    private const int TASK_HISTORY_DAYS = 30;

    private const int DAYS_PER_PERIOD = 7;

    private const string TABLE_SIZE_CHECK = 'DatabaseTableSize';

    public function __construct(private HealthCheckTrends $healthCheckTrends) {}

    /**
     * The state of each scheduled task's duration and then of each measured table's growth.
     *
     * @return list<MonitoringStateData>
     */
    public function detect(): array
    {
        return [...$this->taskDurationStates(), ...$this->tableGrowthStates()];
    }

    /**
     * @return list<MonitoringStateData>
     */
    private function taskDurationStates(): array
    {
        $states = [];

        foreach (MonitoredScheduledTask::query()->orderBy('id')->get() as $monitoredScheduledTask) {
            $states[] = $this->taskDurationState($monitoredScheduledTask);
        }

        return $states;
    }

    /**
     * Compare the task's last finished run with the median of the earlier ones. The median, unlike the average,
     * barely moves with a few slow runs, so a task that stays slow does not soon look normal.
     */
    private function taskDurationState(MonitoredScheduledTask $monitoredScheduledTask): MonitoringStateData
    {
        $runtimes = $this->runtimes($monitoredScheduledTask);
        $lastRuntime = $runtimes->pop();
        $usualRuntime = $runtimes->median();

        if ($lastRuntime === null || $usualRuntime === null || $runtimes->count() < Config::integer('module.admin_monitoring.incidents.anomalies.slow_task_minimum_runs')) {
            return $this->taskState($monitoredScheduledTask, MonitoringState::Unknown);
        }

        $isSlow = $lastRuntime > $usualRuntime * Config::integer('module.admin_monitoring.incidents.anomalies.slow_task_factor')
            && $lastRuntime - $usualRuntime >= Config::integer('module.admin_monitoring.incidents.anomalies.slow_task_minimum_extra_seconds');

        if (! $isSlow) {
            return $this->taskState($monitoredScheduledTask, MonitoringState::Healthy);
        }

        return $this->taskState($monitoredScheduledTask, MonitoringState::Warning, TranslatedText::of('admin/monitoring.incidents.anomalies.slow_task', [
            'runtime' => ScheduledTasksTable::duration($lastRuntime),
            'usual' => ScheduledTasksTable::duration((float) $usualRuntime),
        ]));
    }

    private function taskState(MonitoredScheduledTask $monitoredScheduledTask, MonitoringState $monitoringState, ?string $message = null): MonitoringStateData
    {
        return new MonitoringStateData(
            targetType: MonitoringTargetType::ScheduledTask,
            targetKey: $monitoredScheduledTask->name,
            state: $monitoringState,
            message: $message,
        );
    }

    /**
     * The seconds each finished run the scheduler started took, oldest first. The manual runs are left out, because
     * they run inside the panel's request.
     *
     * @return Collection<int, float>
     */
    private function runtimes(MonitoredScheduledTask $monitoredScheduledTask): Collection
    {
        return MonitoredScheduledTaskLogItem::query()
            ->where('monitored_scheduled_task_id', $monitoredScheduledTask->id)
            ->where('type', MonitoredScheduledTaskLogItem::TYPE_FINISHED)
            ->where('created_at', '>=', CarbonImmutable::now()->subDays(self::TASK_HISTORY_DAYS))
            ->whereNull('meta->'.ScheduledTaskRunner::MANUAL_RUN_META_KEY)
            ->orderBy('id')
            ->toBase()
            ->select('meta->runtime as runtime')
            ->pluck('runtime')
            ->filter(static fn (mixed $runtime): bool => is_numeric($runtime))
            ->map(static fn (mixed $runtime): float => (float) $runtime)
            ->values();
    }

    /**
     * @return list<MonitoringStateData>
     */
    private function tableGrowthStates(): array
    {
        $states = [];

        foreach ($this->healthCheckTrends->series(self::TABLE_SIZE_CHECK, 2 * self::DAYS_PER_PERIOD + 1) as $measurementKey => $points) {
            $sizesByDay = [];

            foreach ($points as $point) {
                $sizesByDay[$point['at']->toDateString()] = $point['value'];
            }

            $states[] = $this->tableGrowthState(Str::after($measurementKey, HealthCheckMeasurements::TABLE_SIZE_KEY_PREFIX), $sizesByDay);
        }

        return $states;
    }

    /**
     * Compare what the table grew in the last 7 days with the 7 before. A table that shrank then, for example after
     * a prune, counts as not having grown.
     *
     * @param  array<string, float>  $sizesByDay
     */
    private function tableGrowthState(string $tableName, array $sizesByDay): MonitoringStateData
    {
        $today = CarbonImmutable::today();
        $sizeNow = $sizesByDay[$today->toDateString()] ?? null;
        $sizeOnePeriodAgo = $sizesByDay[$today->subDays(self::DAYS_PER_PERIOD)->toDateString()] ?? null;
        $sizeTwoPeriodsAgo = $sizesByDay[$today->subDays(2 * self::DAYS_PER_PERIOD)->toDateString()] ?? null;

        if ($sizeNow === null || $sizeOnePeriodAgo === null || $sizeTwoPeriodsAgo === null) {
            return $this->tableState($tableName, MonitoringState::Unknown);
        }

        $currentGrowth = $sizeNow - $sizeOnePeriodAgo;
        $previousGrowth = max(0.0, $sizeOnePeriodAgo - $sizeTwoPeriodsAgo);

        $growsTooFast = $currentGrowth > $previousGrowth * Config::integer('module.admin_monitoring.incidents.anomalies.table_growth_factor')
            && $currentGrowth >= Config::integer('module.admin_monitoring.incidents.anomalies.table_growth_minimum_mb');

        if (! $growsTooFast) {
            return $this->tableState($tableName, MonitoringState::Healthy);
        }

        return $this->tableState($tableName, MonitoringState::Warning, TranslatedText::of('admin/monitoring.incidents.anomalies.table_growth', [
            'table' => $tableName,
            'current' => (string) Number::format($currentGrowth, maxPrecision: 1, locale: app()->getLocale()),
            'previous' => (string) Number::format($previousGrowth, maxPrecision: 1, locale: app()->getLocale()),
        ]));
    }

    private function tableState(string $tableName, MonitoringState $monitoringState, ?string $message = null): MonitoringStateData
    {
        return new MonitoringStateData(
            targetType: MonitoringTargetType::HealthCheck,
            targetKey: self::TABLE_SIZE_CHECK,
            state: $monitoringState,
            message: $message,
            subject: $tableName,
        );
    }
}
