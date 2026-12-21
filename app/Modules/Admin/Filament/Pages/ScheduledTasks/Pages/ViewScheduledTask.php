<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Pages;

use App\Modules\Admin\Checks\ScheduledTasksCheck;
use App\Modules\Admin\Data\ScheduledTaskRunSlotData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Enums\ScheduledTaskRunSlotStatus;
use App\Modules\Admin\Filament\Concerns\HasPageDescription;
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
use Illuminate\Support\Facades\Config;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Override;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Throwable;

/**
 * @phpstan-type NextRun array{at: string, ago: string}
 * @phpstan-type TaskHeader array{
 *     icon: Heroicon,
 *     lastRun: string,
 *     status: array{label: string, icon: Heroicon, tone: string},
 *     schedule: string,
 *     nextRuns: list<NextRun>,
 * }
 * @phpstan-type TechnicalDetail array{label: string, value: string, isCode: bool, hint: string|null}
 * @phpstan-type RecentRun array{date: string, details: list<string>, result: array{label: string, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'}}
 * @phpstan-type RecentRunsSummary array{finished: int, total: int, problem: array{text: string, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'}|null}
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
    use HasPageDescription;
    use ManagesMonitoringTarget;
    use ReadsDashboardBackupSummary;

    /**
     * The tasks that make or check the backups, whose page links to Backups.
     *
     * @var list<string>
     */
    private const array BACKUP_TASKS = ['database-backup', 'backup:monitor'];

    /**
     * The most characters of an error the mark of a run shows; the history has the whole message.
     */
    private const int RECENT_RUN_ERROR_LIMIT = 160;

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

    #[Override]
    public function getSubheading(): HtmlString
    {
        return self::pageDescription(ScheduledTasksTable::taskDescription($this->task()));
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
        $dateFormat = TranslatedText::of('admin/scheduled-tasks.date_format_with_weekday');
        $lastRunAt = $this->dateWithAge($monitoredScheduledTask->last_started_at?->toImmutable());

        return [
            'icon' => ScheduledTasksTable::taskIcon($monitoredScheduledTask),
            'lastRun' => $lastRunAt === null
                ? TranslatedText::of('admin/scheduled-tasks.detail.header.no_last_run')
                : TranslatedText::of('admin/scheduled-tasks.detail.header.last_run', ['date' => $lastRunAt]),
            'status' => [
                'label' => TranslatedText::of("admin/scheduled-tasks.statuses.{$status}"),
                ...ScheduledTasksOverview::STATUS_STYLES[$status],
            ],
            'schedule' => ScheduledTasksTable::schedule($monitoredScheduledTask->cron_expression),
            'nextRuns' => array_map(
                static fn (CarbonImmutable $nextRunAt): array => [
                    'at' => $nextRunAt->translatedFormat($dateFormat),
                    'ago' => $nextRunAt->diffForHumans(),
                ],
                $scheduledTaskMonitor->nextRunsAt($monitoredScheduledTask),
            ),
        ];
    }

    /**
     * How the task is registered, one row per fact. What a developer would paste elsewhere is marked as code, and
     * the view adds a button that copies it.
     *
     * @return list<TechnicalDetail>
     */
    public function technicalDetails(): array
    {
        $monitoredScheduledTask = $this->task();
        $timezone = $monitoredScheduledTask->timezone;
        $label = static fn (string $key): string => TranslatedText::of("admin/scheduled-tasks.detail.header.{$key}");

        return [
            ['label' => $label('stored_name'), 'value' => $monitoredScheduledTask->name, 'isCode' => true, 'hint' => null],
            ['label' => $label('type'), 'value' => ScheduledTasksTable::typeLabel((string) $monitoredScheduledTask->type), 'isCode' => false, 'hint' => $monitoredScheduledTask->type === 'job' ? TranslatedText::of('admin/scheduled-tasks.detail.output.not_stored') : null],
            ['label' => $label('cron_expression'), 'value' => $monitoredScheduledTask->cron_expression, 'isCode' => true, 'hint' => null],
            ['label' => $label('timezone'), 'value' => \is_string($timezone) && $timezone !== '' ? $timezone : Config::string('app.timezone'), 'isCode' => false, 'hint' => null],
            [
                'label' => $label('grace_time'),
                'value' => trans_choice('admin/scheduled-tasks.detail.header.grace_time_minutes', $monitoredScheduledTask->grace_time_in_minutes),
                'isCode' => false,
                'hint' => $label('grace_time_hint'),
            ],
        ];
    }

    /**
     * The last times the task was due, oldest first, with what happened to each one, and their summary. The oldest
     * ones the history says nothing about are left out, so there are none for a task that was just registered.
     *
     * @return array{runs: list<RecentRun>, summary: RecentRunsSummary|null}
     */
    public function recentRuns(): array
    {
        $monitoredScheduledTask = $this->task();
        $slots = resolve(ScheduledTaskRunSlots::class)->lastSlots($monitoredScheduledTask);
        $firstKnownPosition = array_find_key($slots, static fn (ScheduledTaskRunSlotData $slot): bool => $slot->status !== ScheduledTaskRunSlotStatus::NoData);
        $slots = $firstKnownPosition === null ? [] : \array_slice($slots, $firstKnownPosition);
        $dateFormat = TranslatedText::of('admin/scheduled-tasks.date_format');

        $runs = array_map(fn (ScheduledTaskRunSlotData $slot): array => [
            'date' => CarbonImmutable::parse($slot->dueAt)->translatedFormat($dateFormat),
            'details' => $this->recentRunDetails($slot, $monitoredScheduledTask->grace_time_in_minutes),
            'result' => ['label' => $slot->status->label(), 'icon' => $slot->status->icon(), 'tone' => $slot->status->tone()],
        ], $slots);

        return ['runs' => $runs, 'summary' => $this->recentRunsSummary($slots)];
    }

    /**
     * What the mark of a run tells about it: when it started, how long it took and its error, or why there was no run.
     *
     * @return list<string>
     */
    private function recentRunDetails(ScheduledTaskRunSlotData $scheduledTaskRunSlotData, int $graceTimeInMinutes): array
    {
        $details = [];

        if ($scheduledTaskRunSlotData->startedAt !== null) {
            $details[] = TranslatedText::of('admin/scheduled-tasks.detail.recent_runs.details.started_at', [
                'time' => CarbonImmutable::parse($scheduledTaskRunSlotData->startedAt)->format('H:i:s'),
            ]);
        }

        if ($scheduledTaskRunSlotData->runtimeInSeconds !== null) {
            $details[] = TranslatedText::of('admin/scheduled-tasks.detail.recent_runs.details.duration', [
                'duration' => ScheduledTasksTable::duration($scheduledTaskRunSlotData->runtimeInSeconds),
            ]);
        }

        if ($scheduledTaskRunSlotData->failureMessage !== null) {
            $details[] = Str::limit($scheduledTaskRunSlotData->failureMessage, self::RECENT_RUN_ERROR_LIMIT);
        }

        $reason = match ($scheduledTaskRunSlotData->status) {
            ScheduledTaskRunSlotStatus::Missed, ScheduledTaskRunSlotStatus::Pending => trans_choice(
                "admin/scheduled-tasks.detail.recent_runs.details.{$scheduledTaskRunSlotData->status->value}",
                $graceTimeInMinutes,
            ),
            ScheduledTaskRunSlotStatus::Skipped, ScheduledTaskRunSlotStatus::NoData => TranslatedText::of(
                "admin/scheduled-tasks.detail.recent_runs.details.{$scheduledTaskRunSlotData->status->value}",
            ),
            default => null,
        };

        return $reason === null ? $details : [...$details, $reason];
    }

    /**
     * How many of the runs whose result is already known finished, and the failed or missed runs in a row at the
     * end, if any. Null while no result is known.
     *
     * @param  list<ScheduledTaskRunSlotData>  $slots
     * @return RecentRunsSummary|null
     */
    private function recentRunsSummary(array $slots): ?array
    {
        $statuses = array_values(array_filter(
            array_column($slots, 'status'),
            static fn (ScheduledTaskRunSlotStatus $status): bool => ! \in_array($status, [
                ScheduledTaskRunSlotStatus::NoData,
                ScheduledTaskRunSlotStatus::Pending,
                ScheduledTaskRunSlotStatus::Running,
            ], true),
        ));

        if ($statuses === []) {
            return null;
        }

        $newestFirst = array_reverse($statuses);
        $lastStatus = $newestFirst[0];
        $streak = array_find_key($newestFirst, static fn (ScheduledTaskRunSlotStatus $status): bool => $status !== $lastStatus) ?? \count($newestFirst);

        return [
            'finished' => \count(array_keys($statuses, ScheduledTaskRunSlotStatus::Finished, true)),
            'total' => \count($statuses),
            'problem' => \in_array($lastStatus, [ScheduledTaskRunSlotStatus::Failed, ScheduledTaskRunSlotStatus::Missed], true)
                ? [
                    'text' => trans_choice("admin/scheduled-tasks.detail.recent_runs.last_{$lastStatus->value}", $streak),
                    'icon' => $lastStatus->icon(),
                    'tone' => $lastStatus->tone(),
                ]
                : null,
        ];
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
                'since' => $this->dateWithAge($scheduledTaskMonitor->failingSince([$monitoredScheduledTask])[$monitoredScheduledTask->id] ?? null),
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
