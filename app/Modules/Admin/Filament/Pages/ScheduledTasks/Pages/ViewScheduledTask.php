<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Pages;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Support\Translation\TranslatedText;
use App\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;
use Override;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

/**
 * @phpstan-type NextRun array{at: string, ago: string}
 * @phpstan-type TaskHeader array{
 *     label: string,
 *     icon: Heroicon,
 *     storedName: string|null,
 *     description: string,
 *     status: string,
 *     statusColor: string,
 *     schedule: string,
 *     cronExpression: string,
 *     timezone: string,
 *     graceTime: string,
 *     nextRuns: list<NextRun>,
 * }
 *
 * Read-only page of one scheduled task, at `/admin/scheduled-tasks/{task}`: what it does, its status, schedule,
 * grace time and next runs. It is reached from the scheduled tasks table, not from the navigation. The task id is
 * locked and the task is read again on every request, so a request cannot swap it for another one.
 */
class ViewScheduledTask extends Page
{
    #[Override]
    protected static ?string $slug = 'scheduled-tasks/view';

    #[Override]
    protected static bool $shouldRegisterNavigation = false;

    #[Override]
    protected string $view = 'admin::filament.scheduled-tasks.view-scheduled-task';

    #[Locked]
    public int $taskId;

    #[Override]
    public static function getRoutePath(Panel $panel): string
    {
        return '/scheduled-tasks/{task}';
    }

    public static function canAccess(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    public function mount(string $task): void
    {
        abort_unless(ctype_digit($task), 404);

        $this->taskId = (int) $task;
        $this->task();
    }

    /**
     * The task of the page, read again on every request; a task removed since responds with not found.
     */
    public function task(): MonitoredScheduledTask
    {
        return MonitoredScheduledTask::query()->findOrFail($this->taskId);
    }

    #[Override]
    public function getTitle(): string
    {
        return ScheduledTasksTable::taskLabel($this->task());
    }

    /**
     * @return array<int|string, string>
     */
    #[Override]
    public function getBreadcrumbs(): array
    {
        return [
            ScheduledTasks::getUrl() => TranslatedText::of('admin/monitoring.scheduled_tasks.title'),
            TranslatedText::of('admin/monitoring.scheduled_tasks.detail.breadcrumb'),
        ];
    }

    /**
     * Everything the header shows, ready to print.
     *
     * @return TaskHeader
     */
    public function header(): array
    {
        $monitoredScheduledTask = $this->task();
        $scheduledTaskMonitor = resolve(ScheduledTaskMonitor::class);
        $label = ScheduledTasksTable::taskLabel($monitoredScheduledTask);
        $status = $scheduledTaskMonitor->status($monitoredScheduledTask);
        $dateFormat = TranslatedText::of('admin/monitoring.scheduled_tasks.date_format');
        $timezone = $monitoredScheduledTask->timezone;

        return [
            'label' => $label,
            'icon' => ScheduledTasksTable::taskIcon($monitoredScheduledTask),
            'storedName' => $label === $monitoredScheduledTask->name ? null : $monitoredScheduledTask->name,
            'description' => ScheduledTasksTable::taskDescription($monitoredScheduledTask),
            'status' => TranslatedText::of("admin/monitoring.scheduled_tasks.statuses.{$status}"),
            'statusColor' => ScheduledTasksTable::statusColor($status),
            'schedule' => ScheduledTasksTable::schedule($monitoredScheduledTask->cron_expression),
            'cronExpression' => $monitoredScheduledTask->cron_expression,
            'timezone' => \is_string($timezone) && $timezone !== '' ? $timezone : config('app.timezone'),
            'graceTime' => trans_choice(
                'admin/monitoring.scheduled_tasks.detail.header.grace_time_minutes',
                $monitoredScheduledTask->grace_time_in_minutes,
                ['count' => $monitoredScheduledTask->grace_time_in_minutes],
            ),
            'nextRuns' => array_map(
                static fn (CarbonImmutable $nextRunAt): array => [
                    'at' => $nextRunAt->translatedFormat($dateFormat),
                    'ago' => $nextRunAt->diffForHumans(),
                ],
                $scheduledTaskMonitor->nextRunsAt($monitoredScheduledTask),
            ),
        ];
    }
}
