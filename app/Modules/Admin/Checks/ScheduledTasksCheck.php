<?php

declare(strict_types=1);

namespace App\Modules\Admin\Checks;

use App\Modules\Admin\Services\ScheduledTaskMonitor;
use Override;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

/**
 * Fails when a monitored scheduled task is late or its last run failed, naming those tasks, so they reach the
 * health page, `/up` and the health notifications. `ScheduledTaskMonitor` decides each task's status.
 *
 * `health:check` runs in English, so the summary is a fixed text the panel translates (`Ok` or `Needs attention`);
 * the message names the tasks by their stored names, and the meta keeps the counts and the names.
 */
class ScheduledTasksCheck extends Check
{
    public const string NEEDS_ATTENTION_SUMMARY = 'Needs attention';

    #[Override]
    public function run(): Result
    {
        $scheduledTaskMonitor = resolve(ScheduledTaskMonitor::class);
        $monitoredScheduledTasks = MonitoredScheduledTask::query()->orderBy('name')->get();

        $lateTaskNames = [];
        $failedTaskNames = [];

        foreach ($monitoredScheduledTasks as $monitoredScheduledTask) {
            $status = $scheduledTaskMonitor->status($monitoredScheduledTask);

            if ($status === ScheduledTaskMonitor::STATUS_LATE) {
                $lateTaskNames[] = $monitoredScheduledTask->name;
            } elseif ($status === ScheduledTaskMonitor::STATUS_FAILED) {
                $failedTaskNames[] = $monitoredScheduledTask->name;
            }
        }

        $result = Result::make()->meta([
            'monitored' => $monitoredScheduledTasks->count(),
            'late' => $lateTaskNames,
            'failed' => $failedTaskNames,
        ]);

        if ($lateTaskNames === [] && $failedTaskNames === []) {
            return $result->ok();
        }

        return $result
            ->shortSummary(self::NEEDS_ATTENTION_SUMMARY)
            ->failed($this->failureMessage($lateTaskNames, $failedTaskNames));
    }

    /**
     * The late and the failed tasks, for example `Late: activity-log:purge. Failed: backup:monitor.`
     *
     * @param  list<string>  $lateTaskNames
     * @param  list<string>  $failedTaskNames
     */
    private function failureMessage(array $lateTaskNames, array $failedTaskNames): string
    {
        $sentences = [];

        if ($lateTaskNames !== []) {
            $sentences[] = 'Late: '.implode(', ', $lateTaskNames).'.';
        }

        if ($failedTaskNames !== []) {
            $sentences[] = 'Failed: '.implode(', ', $failedTaskNames).'.';
        }

        return implode(' ', $sentences);
    }
}
