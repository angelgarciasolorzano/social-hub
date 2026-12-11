<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Pages\ViewScheduledTask;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\Admin\Services\ScheduledTaskRunner;
use App\Support\Translation\TranslatedText;
use App\User\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

/**
 * @phpstan-type HistoryEntry array{
 *     key: int,
 *     result: string,
 *     label: string,
 *     icon: Heroicon,
 *     at: string,
 *     ago: string,
 *     duration: string|null,
 *     memory: string|null,
 *     exitCode: int|null,
 *     error: string|null,
 *     manual: bool,
 * }
 */
class ScheduledTasksTable
{
    private const int FAILURE_MESSAGE_LIMIT = 300;

    /**
     * The badge color of each status: late runs stand out in amber, a skipped or never-run task stays neutral.
     *
     * @var array<string, string>
     */
    private const array STATUS_COLORS = [
        ScheduledTaskMonitor::STATUS_FINISHED => 'success',
        ScheduledTaskMonitor::STATUS_FAILED => 'danger',
        ScheduledTaskMonitor::STATUS_RUNNING => 'info',
        ScheduledTaskMonitor::STATUS_LATE => 'warning',
        ScheduledTaskMonitor::STATUS_SKIPPED => 'gray',
        ScheduledTaskMonitor::STATUS_NEVER_RAN => 'gray',
    ];

    /**
     * The icon of each known task, keyed like its translation (see `taskKey()`).
     *
     * @var array<string, Heroicon>
     */
    private const array TASK_ICONS = [
        'database_backup' => Heroicon::OutlinedCircleStack,
        'backup_monitor' => Heroicon::OutlinedArchiveBox,
        'horizon_snapshot' => Heroicon::OutlinedChartBar,
        'activity_log_purge' => Heroicon::OutlinedTrash,
        'monitoring_history_prune' => Heroicon::OutlinedTrash,
        'trusted_devices_purge' => Heroicon::OutlinedTrash,
    ];

    /**
     * The icon of each run result in the history.
     *
     * @var array<string, Heroicon>
     */
    private const array RESULT_ICONS = [
        MonitoredScheduledTaskLogItem::TYPE_STARTING => Heroicon::OutlinedArrowPath,
        MonitoredScheduledTaskLogItem::TYPE_FINISHED => Heroicon::OutlinedCheckCircle,
        MonitoredScheduledTaskLogItem::TYPE_FAILED => Heroicon::OutlinedXCircle,
        MonitoredScheduledTaskLogItem::TYPE_SKIPPED => Heroicon::OutlinedMinusCircle,
    ];

    public static function configure(Table $table): Table
    {
        $scheduledTaskMonitor = resolve(ScheduledTaskMonitor::class);
        $dateFormat = TranslatedText::of('admin/monitoring.scheduled_tasks.date_format');
        $never = TranslatedText::of('admin/monitoring.scheduled_tasks.never');

        /** @var array<int, float>|null $runtimesOfShownTasks */
        $runtimesOfShownTasks = null;

        return $table
            ->query(MonitoredScheduledTask::query())
            ->defaultSort('name')
            ->recordUrl(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => ViewScheduledTask::getUrl(['task' => $monitoredScheduledTask->id]))
            ->columns([
                TextColumn::make('name')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.name'))
                    ->icon(static fn (MonitoredScheduledTask $monitoredScheduledTask): Heroicon => self::taskIcon($monitoredScheduledTask))
                    ->iconColor('gray')
                    ->weight('medium')
                    ->formatStateUsing(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => self::taskLabel($monitoredScheduledTask))
                    ->description(static fn (MonitoredScheduledTask $monitoredScheduledTask): ?string => self::taskLabel($monitoredScheduledTask) === $monitoredScheduledTask->name
                        ? null
                        : Str::limit($monitoredScheduledTask->name, 60))
                    ->tooltip(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => $monitoredScheduledTask->name)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.status'))
                    ->badge()
                    ->state(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => $scheduledTaskMonitor->status($monitoredScheduledTask))
                    ->formatStateUsing(static fn (string $state): string => TranslatedText::of("admin/monitoring.scheduled_tasks.statuses.{$state}"))
                    ->color(static fn (string $state): string => self::statusColor($state))
                    ->tooltip(static fn (MonitoredScheduledTask $monitoredScheduledTask, string $state): ?string => $state === ScheduledTaskMonitor::STATUS_FAILED
                        ? self::lastFailureMessage($monitoredScheduledTask)
                        : null),
                TextColumn::make('cron_expression')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.cron_expression'))
                    ->formatStateUsing(static fn (string $state): string => self::schedule($state))
                    ->tooltip(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => $monitoredScheduledTask->cron_expression),
                TextColumn::make('next_run_at')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.next_run_at'))
                    ->state(static fn (MonitoredScheduledTask $monitoredScheduledTask): ?string => $scheduledTaskMonitor->nextRunAt($monitoredScheduledTask)?->toIso8601String())
                    ->since()
                    ->dateTimeTooltip($dateFormat)
                    ->placeholder(TranslatedText::of('admin/monitoring.scheduled_tasks.never_scheduled')),
                TextColumn::make('last_started_at')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.last_started_at'))
                    ->dateTime($dateFormat)
                    ->placeholder($never)
                    ->sortable(),
                TextColumn::make('duration')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.duration'))
                    ->state(static function (MonitoredScheduledTask $monitoredScheduledTask, HasTable $livewire) use ($scheduledTaskMonitor, &$runtimesOfShownTasks): ?float {
                        $runtimesOfShownTasks ??= $scheduledTaskMonitor->lastRuntimesInSeconds(self::shownTasks($livewire));

                        return $runtimesOfShownTasks[$monitoredScheduledTask->id] ?? null;
                    })
                    ->formatStateUsing(static fn (float $state): string => self::duration($state))
                    ->placeholder($never),
                TextColumn::make('type')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.type'))
                    ->formatStateUsing(static fn (string $state): string => self::translationOrFallback("admin/monitoring.scheduled_tasks.types.{$state}", $state))
                    ->toggleable(),
                TextColumn::make('last_finished_at')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.last_finished_at'))
                    ->dateTime($dateFormat)
                    ->placeholder($never)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_failed_at')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.last_failed_at'))
                    ->dateTime($dateFormat)
                    ->placeholder($never)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.filters.status'))
                    ->options(array_combine(
                        ScheduledTaskMonitor::STATUSES,
                        array_map(
                            static fn (string $status): string => TranslatedText::of("admin/monitoring.scheduled_tasks.statuses.{$status}"),
                            ScheduledTaskMonitor::STATUSES,
                        ),
                    ))
                    ->query(static fn (Builder $query, array $data): Builder => \is_string($data['value'] ?? null) && $data['value'] !== ''
                        ? $query->whereKey(self::taskIdsWithStatus($scheduledTaskMonitor, $data['value']))
                        : $query),
            ])
            ->recordActions([
                self::historyAction($scheduledTaskMonitor),
                self::runNowAction($scheduledTaskMonitor),
            ])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading(TranslatedText::of('admin/monitoring.scheduled_tasks.empty_state.heading'))
            ->emptyStateDescription(TranslatedText::of('admin/monitoring.scheduled_tasks.empty_state.description'));
    }

    /**
     * The task's name in the panel's language, from `admin/monitoring.scheduled_tasks.tasks.*`, or its
     * stored name when it has none.
     */
    public static function taskLabel(MonitoredScheduledTask $monitoredScheduledTask): string
    {
        return self::translationOrFallback(
            'admin/monitoring.scheduled_tasks.tasks.'.self::taskKey($monitoredScheduledTask),
            $monitoredScheduledTask->name,
        );
    }

    /**
     * What the task does in plain words, from `admin/monitoring.scheduled_tasks.detail.descriptions.*`, or a
     * generic text for a task with none.
     */
    public static function taskDescription(MonitoredScheduledTask $monitoredScheduledTask): string
    {
        return self::translationOrFallback(
            'admin/monitoring.scheduled_tasks.detail.descriptions.'.self::taskKey($monitoredScheduledTask),
            TranslatedText::of('admin/monitoring.scheduled_tasks.detail.descriptions.generic'),
        );
    }

    /**
     * The badge color of a status of `ScheduledTaskMonitor`.
     */
    public static function statusColor(string $status): string
    {
        return self::STATUS_COLORS[$status] ?? 'gray';
    }

    /**
     * The task's icon: a database, an archive, a chart or a bin for the known tasks, a clock for any other.
     */
    public static function taskIcon(MonitoredScheduledTask $monitoredScheduledTask): Heroicon
    {
        return self::TASK_ICONS[self::taskKey($monitoredScheduledTask)] ?? Heroicon::OutlinedClock;
    }

    /**
     * The cron expression in words for the usual schedules (every minute, every few minutes, hourly and
     * daily), or the expression itself for any other.
     */
    public static function schedule(string $cronExpression): string
    {
        $fields = preg_split('/\s+/', trim($cronExpression));

        if ($fields === false || \count($fields) !== 5 || \array_slice($fields, 2) !== ['*', '*', '*']) {
            return $cronExpression;
        }

        [$minute, $hour] = $fields;

        return match (true) {
            $minute === '*' && $hour === '*' => TranslatedText::of('admin/monitoring.scheduled_tasks.schedules.every_minute'),
            preg_match('/^\*\/(\d+)$/', $minute, $everyMinutes) === 1 && $hour === '*' => TranslatedText::of(
                'admin/monitoring.scheduled_tasks.schedules.every_minutes',
                ['minutes' => (int) $everyMinutes[1]],
            ),
            ctype_digit($minute) && $hour === '*' => TranslatedText::of(
                'admin/monitoring.scheduled_tasks.schedules.hourly_at',
                ['minute' => \sprintf('%02d', (int) $minute)],
            ),
            ctype_digit($minute) && ctype_digit($hour) => TranslatedText::of(
                'admin/monitoring.scheduled_tasks.schedules.daily_at',
                ['time' => \sprintf('%02d:%02d', (int) $hour, (int) $minute)],
            ),
            default => $cronExpression,
        };
    }

    /**
     * A run's duration in the panel's language: seconds with one decimal under a minute, whole minutes and
     * seconds above.
     */
    public static function duration(float $seconds): string
    {
        if ($seconds < 60) {
            $formattedSeconds = Number::format($seconds, maxPrecision: 1, locale: app()->getLocale());

            return TranslatedText::of('admin/monitoring.scheduled_tasks.duration_seconds', [
                'seconds' => $formattedSeconds === false ? (string) round($seconds, 1) : $formattedSeconds,
            ]);
        }

        $wholeSeconds = (int) round($seconds);

        return TranslatedText::of('admin/monitoring.scheduled_tasks.duration_minutes', [
            'minutes' => intdiv($wholeSeconds, 60),
            'seconds' => $wholeSeconds % 60,
        ]);
    }

    /**
     * The runs of the task, newest first, as the history slide-over shows them: the result with its icon, the
     * time, the duration, memory, exit code and error the log recorded, and whether an administrator ran it from
     * the panel.
     *
     * @return list<HistoryEntry>
     */
    public static function historyEntries(ScheduledTaskMonitor $scheduledTaskMonitor, MonitoredScheduledTask $monitoredScheduledTask): array
    {
        $dateFormat = TranslatedText::of('admin/monitoring.scheduled_tasks.date_format');

        return array_values($scheduledTaskMonitor->recentRuns($monitoredScheduledTask)
            ->map(static function (MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem) use ($dateFormat): array {
                $meta = $monitoredScheduledTaskLogItem->meta ?? [];
                $createdAt = $monitoredScheduledTaskLogItem->created_at;
                $runtime = $meta['runtime'] ?? null;
                $memory = $meta['memory'] ?? null;
                $exitCode = $meta['exit_code'] ?? null;
                $error = $meta['failure_message'] ?? null;
                $result = $monitoredScheduledTaskLogItem->type;

                return [
                    'key' => $monitoredScheduledTaskLogItem->id,
                    'result' => $result,
                    'label' => TranslatedText::of("admin/monitoring.scheduled_tasks.history.results.{$result}"),
                    'icon' => self::RESULT_ICONS[$result] ?? Heroicon::OutlinedClock,
                    'at' => $createdAt?->translatedFormat($dateFormat) ?? '',
                    'ago' => $createdAt?->diffForHumans() ?? '',
                    'duration' => is_numeric($runtime) && $result !== MonitoredScheduledTaskLogItem::TYPE_STARTING ? self::duration((float) $runtime) : null,
                    'memory' => is_numeric($memory) && (float) $memory > 0 ? Number::fileSize((float) $memory, maxPrecision: 1) : null,
                    'exitCode' => \is_int($exitCode) && $exitCode !== 0 ? $exitCode : null,
                    'error' => \is_string($error) && $error !== '' ? $error : null,
                    'manual' => ($meta[ScheduledTaskRunner::MANUAL_RUN_META_KEY] ?? false) === true,
                ];
            })
            ->all());
    }

    /**
     * The row action that runs a safe task right away, after a confirmation. Only an administrator who may run the
     * checks sees it, and only on the tasks that change no data; the runner checks both again.
     */
    private static function runNowAction(ScheduledTaskMonitor $scheduledTaskMonitor): Action
    {
        return Action::make('runNow')
            ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.run_now.action'))
            ->icon(Heroicon::OutlinedPlay)
            ->color('primary')
            ->visible(static fn (MonitoredScheduledTask $record): bool => self::canRunChecks()
                && $scheduledTaskMonitor->isSafeToRun($record))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedPlay)
            ->modalHeading(static fn (MonitoredScheduledTask $record): string => TranslatedText::of(
                'admin/monitoring.scheduled_tasks.run_now.confirmation_heading',
                ['task' => self::taskLabel($record)],
            ))
            ->modalDescription(TranslatedText::of('admin/monitoring.scheduled_tasks.run_now.confirmation_description'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/monitoring.scheduled_tasks.run_now.confirm'))
            ->action(static function (MonitoredScheduledTask $record): void {
                $authenticatedUser = Filament::auth()->user();
                $taskLabel = self::taskLabel($record);

                try {
                    throw_unless($authenticatedUser instanceof User, AuthorizationException::class);
                    $exitCode = resolve(ScheduledTaskRunner::class)->run($authenticatedUser, $record);
                } catch (AuthorizationException) {
                    Notification::make()
                        ->title(TranslatedText::of('admin/monitoring.scheduled_tasks.run_now.not_allowed'))
                        ->danger()
                        ->send();

                    return;
                }

                $exitCode === 0
                    ? Notification::make()
                        ->title(TranslatedText::of('admin/monitoring.scheduled_tasks.run_now.succeeded', ['task' => $taskLabel]))
                        ->success()
                        ->send()
                    : Notification::make()
                        ->title(TranslatedText::of('admin/monitoring.scheduled_tasks.run_now.failed', ['task' => $taskLabel]))
                        ->body(TranslatedText::of('admin/monitoring.scheduled_tasks.run_now.failed_body'))
                        ->danger()
                        ->send();
            });
    }

    private static function canRunChecks(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringRunChecks->value);
    }

    /**
     * The row action that opens the task's last runs in a slide-over.
     */
    private static function historyAction(ScheduledTaskMonitor $scheduledTaskMonitor): Action
    {
        return Action::make('history')
            ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.history.action'))
            ->icon(Heroicon::OutlinedQueueList)
            ->color('gray')
            ->slideOver()
            ->modalWidth('lg')
            ->modalHeading(static fn (MonitoredScheduledTask $record): string => TranslatedText::of(
                'admin/monitoring.scheduled_tasks.history.heading',
                ['task' => self::taskLabel($record)],
            ))
            ->modalDescription(TranslatedText::of(
                'admin/monitoring.scheduled_tasks.history.description',
                ['count' => ScheduledTaskMonitor::RECENT_RUNS_LIMIT],
            ))
            ->modalContent(static fn (MonitoredScheduledTask $record): View => view('admin::filament.scheduled-tasks.scheduled-task-history', [
                'entries' => self::historyEntries($scheduledTaskMonitor, $record),
            ]))
            ->modalSubmitAction(false);
    }

    /**
     * The translation key of the task: its stored name without arguments, in snake case. A task scheduled
     * with `monitorName('database-backup')` is `database_backup` and `activity-log:purge` is `activity_log_purge`.
     */
    private static function taskKey(MonitoredScheduledTask $monitoredScheduledTask): string
    {
        return Str::of($monitoredScheduledTask->name)->before(' ')->replace([':', '-'], '_')->lower()->toString();
    }

    /**
     * The tasks on the table's current page, to read their durations with one query.
     *
     * @return list<MonitoredScheduledTask>
     */
    private static function shownTasks(HasTable $livewire): array
    {
        $records = $livewire->getTableRecords();
        $items = $records instanceof Collection ? $records->all() : $records->items();

        return array_values(array_filter(
            $items,
            static fn (mixed $record): bool => $record instanceof MonitoredScheduledTask,
        ));
    }

    /**
     * The message of the task's last failed run, cut to a tooltip's length, or null when the log has none.
     */
    private static function lastFailureMessage(MonitoredScheduledTask $monitoredScheduledTask): ?string
    {
        $lastFailure = MonitoredScheduledTaskLogItem::query()
            ->where('monitored_scheduled_task_id', $monitoredScheduledTask->id)
            ->where('type', MonitoredScheduledTaskLogItem::TYPE_FAILED)
            ->latest('id')
            ->first();

        $failureMessage = $lastFailure?->meta['failure_message'] ?? null;

        return \is_string($failureMessage) && $failureMessage !== ''
            ? Str::limit($failureMessage, self::FAILURE_MESSAGE_LIMIT)
            : null;
    }

    /**
     * The ids of the tasks in the given status. The status depends on the schedule and the clock, so it is
     * worked out for each task instead of in SQL; the tasks are few.
     *
     * @return list<int>
     */
    private static function taskIdsWithStatus(ScheduledTaskMonitor $scheduledTaskMonitor, string $status): array
    {
        $taskIds = MonitoredScheduledTask::query()
            ->get()
            ->filter(static fn (MonitoredScheduledTask $monitoredScheduledTask): bool => $scheduledTaskMonitor->status($monitoredScheduledTask) === $status)
            ->map(static fn (MonitoredScheduledTask $monitoredScheduledTask): int => $monitoredScheduledTask->id)
            ->all();

        return array_values($taskIds);
    }

    private static function translationOrFallback(string $translationKey, string $fallback): string
    {
        return Lang::has($translationKey) ? TranslatedText::of($translationKey) : $fallback;
    }
}
