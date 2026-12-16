<?php

declare(strict_types=1);

namespace App\Modules\Admin\Models;

use Illuminate\Console\Scheduling\Event;
use Override;
use PDOException;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask as BaseMonitoredScheduledTask;
use Spatie\ScheduleMonitor\Support\ScheduledTasks\MonitoredScheduledTasks;

/**
 * The package's scheduled task, which the scheduler looks up before and after each command. The package lets a
 * failed lookup stop the whole `schedule:run`, so while the database is down nothing would run, not even the
 * command that announces it. Here a failed lookup only leaves that run out of the history.
 *
 * @mixin IdeHelperMonitoredScheduledTask
 */
class MonitoredScheduledTask extends BaseMonitoredScheduledTask
{
    /**
     * The stored task of the scheduled event, or null when it is left out of the monitor (`doNotMonitor()`) or the
     * database does not answer.
     */
    #[Override]
    public static function findForTask(Event $event): ?BaseMonitoredScheduledTask
    {
        if (resolve(MonitoredScheduledTasks::class)->getDoNotMonitor($event) === true) {
            return null;
        }

        try {
            return parent::findForTask($event);
        } catch (PDOException $pdoException) {
            report($pdoException);

            return null;
        }
    }
}
