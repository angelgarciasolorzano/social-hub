<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Concerns;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskStatisticsOverview;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Facades\Filament;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

/**
 * What the charts of a scheduled task's detail page share: the locked id of their task, read again on every
 * request; the period the page chooses and passes in `days`, as to the indicator cards; the empty state and the
 * monitoring view they require.
 */
trait DrawsScheduledTaskCharts
{
    #[Locked]
    public int $taskId;

    #[Reactive]
    public int $days = ScheduledTaskStatisticsOverview::PERIODS[0];

    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    public function getEmptyStateHeading(): string
    {
        return TranslatedText::of('admin/scheduled-tasks.detail.statistics.no_runs');
    }

    /**
     * The period in days, or the default one when the page passes any other.
     */
    protected function chartDays(): int
    {
        return \in_array($this->days, ScheduledTaskStatisticsOverview::PERIODS, true) ? $this->days : ScheduledTaskStatisticsOverview::PERIODS[0];
    }

    protected function chartTask(): MonitoredScheduledTask
    {
        return MonitoredScheduledTask::query()->findOrFail($this->taskId);
    }
}
