<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Concerns;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskStatisticsOverview;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Facades\Filament;
use Livewire\Attributes\Locked;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

/**
 * What the charts of a scheduled task's detail page share: the locked id of their task, read again on every
 * request; the filter between the last 7 and 30 days, the same periods as the indicator cards; the empty state and
 * the monitoring view they require.
 */
trait DrawsScheduledTaskCharts
{
    #[Locked]
    public int $taskId;

    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    public function getEmptyStateHeading(): string
    {
        return TranslatedText::of('admin/monitoring.scheduled_tasks.detail.statistics.no_runs');
    }

    /**
     * The periods in days, with their labels.
     *
     * @return array<int, string>
     */
    protected function getFilters(): array
    {
        $filters = [];

        foreach (ScheduledTaskStatisticsOverview::PERIODS as $days) {
            $filters[$days] = TranslatedText::of("admin/monitoring.scheduled_tasks.detail.periods.last_{$days}_days");
        }

        return $filters;
    }

    /**
     * The days of the chosen filter, or the default period when the request asked for any other.
     */
    protected function chartDays(): int
    {
        $days = (int) $this->filter;

        return \in_array($days, ScheduledTaskStatisticsOverview::PERIODS, true) ? $days : ScheduledTaskStatisticsOverview::PERIODS[0];
    }

    protected function chartTask(): MonitoredScheduledTask
    {
        return MonitoredScheduledTask::query()->findOrFail($this->taskId);
    }
}
