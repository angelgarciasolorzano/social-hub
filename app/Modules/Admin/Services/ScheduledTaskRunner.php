<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Services\ActivityLogger;
use App\Modules\Admin\Enums\AdminPermission;
use App\User\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Throwable;

/**
 * Runs a scheduled task from the panel, outside its schedule. Only an administrator who may run the monitoring
 * checks can do it, and only for the tasks `ScheduledTaskMonitor::isSafeToRun()` accepts, which change no data.
 * Every run is audited with the task and its exit code, whether it succeeded or not.
 */
final readonly class ScheduledTaskRunner
{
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

        try {
            $exitCode = Artisan::call($monitoredScheduledTask->name);
        } catch (Throwable $throwable) {
            report($throwable);
            $exitCode = 1;
        }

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
