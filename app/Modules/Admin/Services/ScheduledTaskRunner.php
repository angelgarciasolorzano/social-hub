<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Services\ActivityLogger;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\User\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * Runs a scheduled task from the panel, outside its schedule. Only an administrator who may run the monitoring
 * checks can do it, and only for the tasks `ScheduledTaskMonitor::isSafeToRun()` accepts, which change no data.
 * Every run is audited with the task and its exit code, whether it succeeded or not.
 *
 * schedule-monitor only logs the runs the scheduler starts, so the runner logs the manual run itself: one finished
 * or failed log item marked with `MANUAL_RUN_META_KEY`, with who ran it (`MANUAL_RUN_USER_META_KEY`), its duration,
 * memory, exit code and output, which the task's history shows (the output is cut on save like a scheduled run's). It
 * leaves the task's last start, finish and failure alone, so its status keeps following the scheduler: a late task
 * stays late until the scheduler runs it.
 */
final readonly class ScheduledTaskRunner
{
    public const string MANUAL_RUN_META_KEY = 'manual';

    /**
     * The `meta` key of a manual run that holds the id of the administrator who ran it.
     */
    public const string MANUAL_RUN_USER_META_KEY = 'user_id';

    private const int FAILURE_MESSAGE_LENGTH = 255;

    public function __construct(
        private ScheduledTaskMonitor $scheduledTaskMonitor,
        private ActivityLogger $activityLogger,
    ) {}

    /**
     * Run the task's command now and return its exit code: 0 when it succeeded. A command that throws counts as
     * failed with exit code 1, and the exception is reported.
     *
     * @throws AuthorizationException when the administrator may not run checks or the task is not safe to run
     */
    public function run(User $user, MonitoredScheduledTask $monitoredScheduledTask): int
    {
        throw_unless($user->can(AdminPermission::AdminMonitoringRunChecks->value), AuthorizationException::class);
        throw_unless($this->scheduledTaskMonitor->isSafeToRun($monitoredScheduledTask), AuthorizationException::class);

        $startedAt = hrtime(true);
        $failureMessage = null;
        $bufferedOutput = new BufferedOutput;

        try {
            $exitCode = Artisan::call($monitoredScheduledTask->name, [], $bufferedOutput);
        } catch (Throwable $throwable) {
            report($throwable);
            $exitCode = 1;
            $failureMessage = Str::limit($throwable->getMessage(), self::FAILURE_MESSAGE_LENGTH);
        }

        $output = $bufferedOutput->fetch();

        $monitoredScheduledTaskLogItem = new MonitoredScheduledTaskLogItem;
        $monitoredScheduledTaskLogItem->forceFill([
            'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
            'type' => $exitCode === 0 ? MonitoredScheduledTaskLogItem::TYPE_FINISHED : MonitoredScheduledTaskLogItem::TYPE_FAILED,
            'meta' => array_filter([
                self::MANUAL_RUN_META_KEY => true,
                self::MANUAL_RUN_USER_META_KEY => $user->id,
                'runtime' => round((hrtime(true) - $startedAt) / 1_000_000_000, 2),
                'memory' => memory_get_usage(true),
                'exit_code' => $exitCode,
                'failure_message' => $failureMessage,
                'output' => trim($output) === '' ? null : $output,
            ], static fn (mixed $value): bool => $value !== null),
        ])->save();

        $this->activityLogger->record(
            ActivityLogAdminEvent::ScheduledTaskRunManually,
            causer: $user,
            properties: [
                'task' => $monitoredScheduledTask->name,
                'exit_code' => $exitCode,
            ],
        );

        return $exitCode;
    }
}
