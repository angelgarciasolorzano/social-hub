<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Checks\ScheduledTasksCheck;
use App\Modules\Admin\Data\MonitoringStateData;
use App\Modules\Admin\Enums\MonitoringState;
use App\Modules\Admin\Enums\MonitoringTargetType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use Spatie\Health\Checks\Check;
use Spatie\Health\Facades\Health;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

/**
 * Reads the state of every registered health check and scheduled task from what they already stored; it runs
 * nothing. A check needs several runs in a row to count as failing, in warning or healthy
 * (`module.admin_monitoring.incidents.runs_to_open` and `runs_to_recover`). The `ScheduledTasks` check is left out,
 * because each task has its own state.
 */
final readonly class MonitoringStateReader
{
    /**
     * How old the last run of a check can be, in minutes, before its state is unknown: the checks run every minute.
     */
    private const int RESULT_MAX_AGE_IN_MINUTES = 5;

    /**
     * The stored statuses of a run that failed: `crashed` is a check that threw an exception.
     *
     * @var list<string>
     */
    private const array FAILING_STATUSES = ['failed', 'crashed'];

    /**
     * The stored statuses of a run with a problem.
     *
     * @var list<string>
     */
    private const array PROBLEM_STATUSES = [...self::FAILING_STATUSES, 'warning'];

    private const string STATUS_OK = 'ok';

    public function __construct(
        private HealthCheckHistory $healthCheckHistory,
        private ScheduledTaskMonitor $scheduledTaskMonitor,
    ) {}

    /**
     * The state of each registered health check and then of each scheduled task.
     *
     * @return list<MonitoringStateData>
     */
    public function read(): array
    {
        return [...$this->healthCheckStates(), ...$this->scheduledTaskStates()];
    }

    /**
     * @return list<MonitoringStateData>
     */
    private function healthCheckStates(): array
    {
        $runsToOpen = Config::integer('module.admin_monitoring.incidents.runs_to_open');
        $runsToRecover = Config::integer('module.admin_monitoring.incidents.runs_to_recover');
        $recentRuns = $this->recentRunsByCheck(max($runsToOpen, $runsToRecover));
        $states = [];

        /** @var Check $check */
        foreach (Health::registeredChecks() as $check) {
            if ($check instanceof ScheduledTasksCheck) {
                continue;
            }

            $checkName = $check->getName();
            $runs = $recentRuns[$checkName] ?? [];
            $state = $this->stateOfRuns($runs, $runsToOpen, $runsToRecover);
            $hasProblem = $state === MonitoringState::Failing || $state === MonitoringState::Warning;

            $states[] = new MonitoringStateData(
                targetType: MonitoringTargetType::HealthCheck,
                targetKey: $checkName,
                state: $state,
                message: $hasProblem ? $this->textOrNull($runs[0]->notification_message) : null,
                since: $hasProblem ? $this->healthCheckHistory->streakSince($checkName, self::PROBLEM_STATUSES) : null,
            );
        }

        return $states;
    }

    /**
     * The state the latest runs of a check show, newest first. A streak that mixes failures and warnings counts as
     * a warning, so a check that keeps changing between both does not go unnoticed.
     *
     * @param  list<HealthCheckResultHistoryItem>  $runs
     */
    private function stateOfRuns(array $runs, int $runsToOpen, int $runsToRecover): MonitoringState
    {
        $latestRun = $runs[0] ?? null;

        if ($latestRun === null || $latestRun->created_at->lessThan(CarbonImmutable::now()->subMinutes(self::RESULT_MAX_AGE_IN_MINUTES))) {
            return MonitoringState::Unknown;
        }

        return match (true) {
            $this->startsWithRunsIn($runs, $runsToOpen, self::FAILING_STATUSES) => MonitoringState::Failing,
            $this->startsWithRunsIn($runs, $runsToOpen, self::PROBLEM_STATUSES) => MonitoringState::Warning,
            $this->startsWithRunsIn($runs, $runsToRecover, [self::STATUS_OK]) => MonitoringState::Healthy,
            default => MonitoringState::Unknown,
        };
    }

    /**
     * Whether there are that many latest runs and all of them ended with one of the statuses.
     *
     * @param  list<HealthCheckResultHistoryItem>  $runs
     * @param  list<string>  $statuses
     */
    private function startsWithRunsIn(array $runs, int $count, array $statuses): bool
    {
        $latestRuns = \array_slice($runs, 0, $count);

        return \count($latestRuns) === $count
            && array_all($latestRuns, static fn (HealthCheckResultHistoryItem $healthCheckResultHistoryItem): bool => \in_array($healthCheckResultHistoryItem->status, $statuses, true));
    }

    /**
     * The runs of the last minutes, newest first and keyed by check, read with one query whatever the number of
     * checks. The window is wide enough for the runs in a row a state needs.
     *
     * @return array<string, list<HealthCheckResultHistoryItem>>
     */
    private function recentRunsByCheck(int $runsInARow): array
    {
        $historyItems = HealthCheckResultHistoryItem::query()
            ->where('created_at', '>=', CarbonImmutable::now()->subMinutes(self::RESULT_MAX_AGE_IN_MINUTES + $runsInARow))
            ->latest('created_at')
            ->orderByDesc('id')
            ->get(['id', 'check_name', 'status', 'notification_message', 'created_at']);

        $runsByCheck = [];

        foreach ($historyItems as $historyItem) {
            $runsByCheck[$historyItem->check_name][] = $historyItem;
        }

        return $runsByCheck;
    }

    /**
     * @return list<MonitoringStateData>
     */
    private function scheduledTaskStates(): array
    {
        $states = [];

        foreach (MonitoredScheduledTask::query()->orderBy('id')->get() as $monitoredScheduledTask) {
            $states[] = $this->scheduledTaskState($monitoredScheduledTask);
        }

        return $states;
    }

    /**
     * A task is failing when its last run failed or it missed its last due run; healthy when its last run finished.
     */
    private function scheduledTaskState(MonitoredScheduledTask $monitoredScheduledTask): MonitoringStateData
    {
        $status = $this->scheduledTaskMonitor->status($monitoredScheduledTask);

        return new MonitoringStateData(
            targetType: MonitoringTargetType::ScheduledTask,
            targetKey: $monitoredScheduledTask->name,
            state: match ($status) {
                ScheduledTaskMonitor::STATUS_FAILED, ScheduledTaskMonitor::STATUS_LATE => MonitoringState::Failing,
                ScheduledTaskMonitor::STATUS_FINISHED => MonitoringState::Healthy,
                default => MonitoringState::Unknown,
            },
            message: $status === ScheduledTaskMonitor::STATUS_FAILED ? $this->lastFailureMessage($monitoredScheduledTask) : null,
            since: match ($status) {
                ScheduledTaskMonitor::STATUS_FAILED => $monitoredScheduledTask->last_failed_at?->toImmutable(),
                ScheduledTaskMonitor::STATUS_LATE => $this->scheduledTaskMonitor->previousDueAt($monitoredScheduledTask),
                default => null,
            },
        );
    }

    /**
     * What the last failed run the scheduler started reported; a manual run does not change the task's state.
     */
    private function lastFailureMessage(MonitoredScheduledTask $monitoredScheduledTask): ?string
    {
        $failedRun = MonitoredScheduledTaskLogItem::query()
            ->where('monitored_scheduled_task_id', $monitoredScheduledTask->id)
            ->where('type', MonitoredScheduledTaskLogItem::TYPE_FAILED)
            ->whereNull('meta->'.ScheduledTaskRunner::MANUAL_RUN_META_KEY)
            ->latest('id')
            ->first();

        return $this->textOrNull($failedRun?->meta['failure_message'] ?? null);
    }

    private function textOrNull(mixed $text): ?string
    {
        return \is_string($text) && trim($text) !== '' ? $text : null;
    }
}
