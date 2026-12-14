<?php

declare(strict_types=1);

namespace App\Modules\Admin\Listeners;

use App\Modules\Admin\Services\ScheduledTaskMonitor;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

/**
 * Keeps the output that schedule-monitor stores with a run within `ScheduledTaskMonitor::OUTPUT_LIMIT` characters
 * before the log item is saved, so a task that prints a lot does not bloat the history. A cut output is marked with
 * `OUTPUT_TRUNCATED_META_KEY`, which the run history shows as a notice.
 */
class TruncateScheduledTaskRunOutput
{
    public function handle(MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): void
    {
        $meta = $monitoredScheduledTaskLogItem->meta;
        $output = \is_array($meta) ? ($meta['output'] ?? null) : null;

        if (! \is_string($output) || mb_strlen($output) <= ScheduledTaskMonitor::OUTPUT_LIMIT) {
            return;
        }

        $meta['output'] = mb_substr($output, 0, ScheduledTaskMonitor::OUTPUT_LIMIT);
        $meta[ScheduledTaskMonitor::OUTPUT_TRUNCATED_META_KEY] = true;

        $monitoredScheduledTaskLogItem->meta = $meta;
    }
}
