<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Pages;

use App\Modules\Admin\Checks\ScheduledTasksCheck;
use App\Modules\Admin\Data\ScheduledTaskRunSlotData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Enums\ScheduledTaskRunSlotStatus;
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
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTasksOverview;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskStatisticsOverview;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Actions\RequestReportAction;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\Admin\Services\ScheduledTaskRunSlots;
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
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Override;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;
use Throwable;

/**
 * @phpstan-type NextRun array{at: string, ago: string}
 * @phpstan-type TaskHeader array{
 *     icon: Heroicon,
 *     storedName: string,
 *     description: string,
 *     status: array{label: string, icon: Heroicon, tone: string},
 *     schedule: string,
 *     cronExpression: string,
 *     timezone: string,
 *     graceTime: string,
 *     nextRuns: list<NextRun>,
 *     keepsNoOutput: bool,
 * }
 * @phpstan-type RecentRun array{date: string, result: array{label: string, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'}}
 * @phpstan-type RelatedBackups array{url: string, lastBackup: string|null, unavailable: bool}
 * @phpstan-type TaskProblem array{title: string, since: string|null, detail: string, link: array{label: string, url: string}}
 *
 * Page of one scheduled task, at `/admin/scheduled-tasks/{task}`: its status, what it does and, when it is late or
 * failed, its problem with 'Run now' next to it; then its last due times with their result, its next runs, its
 * technical details (folded), one switch between the last 7 and 30 days for its indicator cards and its duration and
 * runs-per-day charts, and its full run history. It is reached from the scheduled tasks table, not from the
 * navigation. The task id is locked and the task is read again on every request, so a request cannot swap it for
 * another one.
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
     * The period of the indicator cards and the charts, in days.
     */
    public int $days = ScheduledTaskStatisticsOverview::PERIODS[0];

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
     * Go back to the default period when the request asked for one the page does not offer.
     */
    public function updatedDays(): void
    {
        if (! \in_array($this->days, ScheduledTaskStatisticsOverview::PERIODS, true)) {
            $this->days = ScheduledTaskStatisticsOverview::PERIODS[0];
        }
    }

    /**
     * The options of the period switch: each period in days with its label.
     *
     * @return array<int, string>
     */
    public function periodOptions(): array
    {
        return array_combine(ScheduledTaskStatisticsOverview::PERIODS, array_map(
            static fn (int $days): string => TranslatedText::of("admin/scheduled-tasks.detail.periods.last_{$days}_days"),
            ScheduledTaskStatisticsOverview::PERIODS,
        ));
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
            ScheduledTasks::getUrl() => TranslatedText::of('admin/scheduled-tasks.title'),
            TranslatedText::of('admin/scheduled-tasks.detail.breadcrumb'),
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
        $status = $scheduledTaskMonitor->status($monitoredScheduledTask);
        $dateFormat = TranslatedText::of('admin/scheduled-tasks.date_format');
        $timezone = $monitoredScheduledTask->timezone;

        return [
            'icon' => ScheduledTasksTable::taskIcon($monitoredScheduledTask),
            'storedName' => $monitoredScheduledTask->name,
            'description' => ScheduledTasksTable::taskDescription($monitoredScheduledTask),
            'status' => [
                'label' => TranslatedText::of("admin/scheduled-tasks.statuses.{$status}"),
                ...ScheduledTasksOverview::STATUS_STYLES[$status],
            ],
            'schedule' => ScheduledTasksTable::schedule($monitoredScheduledTask->cron_expression),
            'cronExpression' => $monitoredScheduledTask->cron_expression,
            'timezone' => \is_string($timezone) && $timezone !== '' ? $timezone : config('app.timezone'),
            'graceTime' => trans_choice(
                'admin/scheduled-tasks.detail.header.grace_time_minutes',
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
     * The last times the task was due, oldest first, with what happened to each one. Empty when the history says
     * nothing about any of them, such as for a task that was just registered.
     *
     * @return list<RecentRun>
     */
    public function recentRuns(): array
    {
        $slots = resolve(ScheduledTaskRunSlots::class)->lastSlots($this->task());
        $dateFormat = TranslatedText::of('admin/scheduled-tasks.date_format');

        if (array_all($slots, static fn (ScheduledTaskRunSlotData $slot): bool => $slot->status === ScheduledTaskRunSlotStatus::NoData)) {
            return [];
        }

        return array_map(static fn (ScheduledTaskRunSlotData $slot): array => [
            'date' => CarbonImmutable::parse($slot->dueAt)->translatedFormat($dateFormat),
            'result' => ['label' => $slot->status->label(), 'icon' => $slot->status->icon(), 'tone' => $slot->status->tone()],
        ], $slots);
    }

    /**
     * Why the task needs attention, or null when it is neither late nor failed: since when it fails with its last
     * error, or when it was due, and the scheduled tasks check that is reporting it.
     *
     * @return TaskProblem|null
     */
    public function problem(): ?array
    {
        $monitoredScheduledTask = $this->task();
        $scheduledTaskMonitor = resolve(ScheduledTaskMonitor::class);
        $link = ['label' => TranslatedText::of('admin/scheduled-tasks.detail.problem.open_check'), 'url' => $this->scheduledTasksCheckUrl()];

        return match ($scheduledTaskMonitor->status($monitoredScheduledTask)) {
            ScheduledTaskMonitor::STATUS_FAILED => [
                'title' => TranslatedText::of('admin/scheduled-tasks.detail.problem.failed'),
                'since' => $this->dateWithAge($this->failingSince($monitoredScheduledTask)),
                'detail' => ScheduledTasksTable::lastFailureMessage($monitoredScheduledTask)
                    ?? TranslatedText::of('admin/scheduled-tasks.detail.problem.no_message'),
                'link' => $link,
            ],
            ScheduledTaskMonitor::STATUS_LATE => [
                'title' => TranslatedText::of('admin/scheduled-tasks.detail.problem.late'),
                'since' => null,
                'detail' => TranslatedText::of('admin/scheduled-tasks.detail.problem.due_at', [
                    'date' => (string) $this->dateWithAge($scheduledTaskMonitor->previousDueAt($monitoredScheduledTask)),
                ]),
                'link' => $link,
            ],
            default => null,
        };
    }

    /**
     * The link to Backups with the date of the last backup, on the two backup tasks and when the administrator may see
     * backups. A backup storage that cannot be read shows as unavailable instead of failing the page.
     *
     * @return RelatedBackups|null
     */
    public function backups(): ?array
    {
        return \in_array($this->task()->name, self::BACKUP_TASKS, true) && BackupManagement::canAccess()
            ? $this->relatedBackups()
            : null;
    }

    /**
     * 'Run now' for the task of the page, with the same rules as in the table. The view puts it next to the problem.
     */
    public function runNowAction(): Action
    {
        return RunScheduledTaskNowAction::make()->record(fn (): MonitoredScheduledTask => $this->task());
    }

    /**
     * 'Export' for the report of the task, and the menu of its severity and notices.
     *
     * @return list<Action|ActionGroup>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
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
        $periodProperties = ['taskId' => $this->taskId, 'days' => $this->days];

        return [
            ScheduledTaskStatisticsOverview::make($periodProperties),
            ScheduledTaskRuntimeChart::make($periodProperties),
            ScheduledTaskRunsChart::make($periodProperties),
            ScheduledTaskRunsTable::make(['taskId' => $this->taskId]),
        ];
    }

    #[Override]
    public function getFooterWidgetsColumns(): int|array
    {
        return ['md' => 2];
    }

    /**
     * When the task started failing: its first failed run after the last one that finished, or its last failure when
     * the history does not reach that far.
     */
    private function failingSince(MonitoredScheduledTask $monitoredScheduledTask): ?CarbonImmutable
    {
        $lastFinishedId = MonitoredScheduledTaskLogItem::query()
            ->where('monitored_scheduled_task_id', $monitoredScheduledTask->id)
            ->where('type', MonitoredScheduledTaskLogItem::TYPE_FINISHED)
            ->max('id');

        $firstFailure = MonitoredScheduledTaskLogItem::query()
            ->where('monitored_scheduled_task_id', $monitoredScheduledTask->id)
            ->where('type', MonitoredScheduledTaskLogItem::TYPE_FAILED)
            ->when($lastFinishedId !== null, static fn (Builder $query): Builder => $query->where('id', '>', $lastFinishedId))
            ->oldest('id')
            ->first();

        return ($firstFailure->created_at ?? $monitoredScheduledTask->last_failed_at)?->toImmutable();
    }

    private function dateWithAge(?CarbonImmutable $date): ?string
    {
        return $date instanceof CarbonImmutable
            ? $date->translatedFormat(TranslatedText::of('admin/scheduled-tasks.date_format')).' ('.$date->diffForHumans().')'
            : null;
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
                : CarbonImmutable::parse($latestCreatedAt)->translatedFormat(TranslatedText::of('admin/scheduled-tasks.date_format')),
            'unavailable' => false,
        ];
    }
}
