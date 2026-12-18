<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Pages;

use App\Modules\Admin\Checks\ScheduledTasksCheck;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Concerns\ManagesMonitoringTarget;
use App\Modules\Admin\Filament\Concerns\ReadsDashboardBackupSummary;
use App\Modules\Admin\Filament\Pages\Backups\BackupManagement;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Actions\RunScheduledTaskNowAction;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskRunsChart;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskRunsTable;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskRuntimeChart;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskStatisticsOverview;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Actions\RequestReportAction;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\WidgetConfiguration;
use Livewire\Attributes\Locked;
use Override;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Throwable;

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
 *     keepsNoOutput: bool,
 * }
 * @phpstan-type RelatedBackups array{url: string, lastBackup: string|null, unavailable: bool}
 * @phpstan-type RelatedHealth array{url: string}
 * @phpstan-type RelatedSection array{backups: RelatedBackups|null, health: RelatedHealth|null}
 *
 * Page of one scheduled task, at `/admin/scheduled-tasks/{task}`: what it does, its status, schedule,
 * grace time and next runs, then its indicator cards, its duration and runs-per-day charts and its full run history,
 * with 'Run now' and the severity and silence of its incident notices in the header, and links to the related pages. It is reached from the scheduled tasks table, not from the navigation. The task id is
 * locked and the task is read again on every request, so a request cannot swap it for another one.
 */
class ViewScheduledTask extends Page
{
    use ManagesMonitoringTarget;
    use ReadsDashboardBackupSummary;

    /**
     * The tasks that make or check the backups, whose page links to Backups.
     *
     * @var list<string>
     */
    private const array BACKUP_TASKS = ['database-backup', 'backup:monitor'];

    #[Override]
    protected static ?string $slug = 'scheduled-tasks/view';

    #[Override]
    protected static bool $shouldRegisterNavigation = false;

    #[Override]
    protected string $view = 'admin::filament.scheduled-tasks.view-scheduled-task';

    #[Locked]
    public int $taskId;

    /**
     * The stored name of the task, read once per request.
     */
    private ?string $taskName = null;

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
            'keepsNoOutput' => $monitoredScheduledTask->type === 'job',
        ];
    }

    /**
     * The links to the related pages: Backups with the date of the last backup on the two backup tasks, when the
     * administrator may see backups, and the scheduled tasks check's detail page when the task is late or failed, since
     * that check is reporting it then. A backup storage that cannot be read shows as unavailable instead of failing the page.
     *
     * @return RelatedSection
     */
    public function related(): array
    {
        $monitoredScheduledTask = $this->task();
        $status = resolve(ScheduledTaskMonitor::class)->status($monitoredScheduledTask);

        return [
            'backups' => \in_array($monitoredScheduledTask->name, self::BACKUP_TASKS, true) && BackupManagement::canAccess()
                ? $this->relatedBackups()
                : null,
            'health' => \in_array($status, [ScheduledTaskMonitor::STATUS_LATE, ScheduledTaskMonitor::STATUS_FAILED], true)
                ? ['url' => $this->scheduledTasksCheckUrl()]
                : null,
        ];
    }

    /**
     * 'Run now' for the task of the page, with the same rules as in the table, 'Export' for its report, and the menu
     * of its severity and notices.
     *
     * @return list<Action|ActionGroup>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            RunScheduledTaskNowAction::make()->record(fn (): MonitoredScheduledTask => $this->task()),
            RequestReportAction::make(MonitoringReportType::ScheduledTask, $this->monitoringTargetKey()),
            $this->monitoringTargetActions(),
        ];
    }

    #[Override]
    protected function monitoringTargetType(): MonitoringTargetType
    {
        return MonitoringTargetType::ScheduledTask;
    }

    #[Override]
    protected function monitoringTargetKey(): ?string
    {
        return $this->taskName ??= $this->task()->name;
    }

    /**
     * The indicator cards over the full width, the two charts side by side and the run history, all of this task.
     *
     * @return list<WidgetConfiguration>
     */
    #[Override]
    protected function getFooterWidgets(): array
    {
        $widgetProperties = ['taskId' => $this->taskId];

        return [
            ScheduledTaskStatisticsOverview::make($widgetProperties),
            ScheduledTaskRuntimeChart::make($widgetProperties),
            ScheduledTaskRunsChart::make($widgetProperties),
            ScheduledTaskRunsTable::make($widgetProperties),
        ];
    }

    #[Override]
    public function getFooterWidgetsColumns(): int|array
    {
        return ['md' => 2];
    }

    /**
     * The detail page of the scheduled tasks check, or the Health page when that check is not registered.
     */
    private function scheduledTasksCheckUrl(): string
    {
        $checkName = ScheduledTasksCheck::new()->getName();

        return ViewHealthCheck::isRegisteredCheck($checkName)
            ? ViewHealthCheck::getUrl(['check' => $checkName])
            : HealthCheckResults::getUrl();
    }

    /**
     * @return RelatedBackups
     */
    private function relatedBackups(): array
    {
        $backupsUrl = BackupManagement::getUrl();
        $authenticatedUser = Filament::auth()->user();

        if (! $authenticatedUser instanceof User) {
            return ['url' => $backupsUrl, 'lastBackup' => null, 'unavailable' => true];
        }

        try {
            $latestCreatedAt = $this->backupSummary($authenticatedUser)->latestCreatedAt;
        } catch (Throwable $throwable) {
            report($throwable);

            return ['url' => $backupsUrl, 'lastBackup' => null, 'unavailable' => true];
        }

        return [
            'url' => $backupsUrl,
            'lastBackup' => $latestCreatedAt === null
                ? null
                : CarbonImmutable::parse($latestCreatedAt)->translatedFormat(TranslatedText::of('admin/monitoring.scheduled_tasks.date_format')),
            'unavailable' => false,
        ];
    }
}
