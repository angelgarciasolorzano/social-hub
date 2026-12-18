<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables;

use App\Modules\Admin\Enums\ScheduledTaskFrequency;
use App\Modules\Admin\Filament\Concerns\FormatsLocalizedNumbers;
use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Actions\RunScheduledTaskNowAction;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Pages\ViewScheduledTask;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTasksOverview;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\Admin\Services\ScheduledTaskRunner;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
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
    use FormatsLocalizedNumbers;
    use HasDashboardHeadingIcon;

    private const int FAILURE_MESSAGE_LIMIT = 300;

    /**
     * The periods of the last run filter.
     *
     * @var list<string>
     */
    private const array LAST_RUN_PERIODS = ['last_24_hours', 'last_7_days', 'older', 'never'];

    /**
     * The most characters of the error shown under a failed status; the tooltip has the rest.
     */
    private const int FAILURE_REASON_LIMIT = 80;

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
        'failed_jobs_prune' => Heroicon::OutlinedTrash,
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
        $dateFormat = TranslatedText::of('admin/scheduled-tasks.date_format');
        $never = TranslatedText::of('admin/scheduled-tasks.never');

        /** @var array<int, float>|null $runtimesOfShownTasks */
        $runtimesOfShownTasks = null;

        /** @var array<int, string>|null $failuresOfShownTasks */
        $failuresOfShownTasks = null;

        return $table
            ->query(MonitoredScheduledTask::query())
            ->heading(self::dashboardHeading(TranslatedText::of('admin/scheduled-tasks.table.heading'), Heroicon::OutlinedQueueList))
            ->description(TranslatedText::of('admin/scheduled-tasks.table.description'))
            ->defaultSort(static fn (Builder $query): Builder => self::problemsFirst($query, $scheduledTaskMonitor))
            ->recordUrl(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => ViewScheduledTask::getUrl(['task' => $monitoredScheduledTask->id]))
            ->columns([
                TextColumn::make('name')
                    ->label(TranslatedText::of('admin/scheduled-tasks.columns.name'))
                    ->weight('medium')
                    ->formatStateUsing(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => self::taskLabel($monitoredScheduledTask))
                    ->tooltip(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => $monitoredScheduledTask->name)
                    ->wrap()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label(TranslatedText::of('admin/scheduled-tasks.columns.status'))
                    ->badge()
                    ->state(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => $scheduledTaskMonitor->status($monitoredScheduledTask))
                    ->formatStateUsing(static fn (string $state): string => TranslatedText::of("admin/scheduled-tasks.statuses.{$state}"))
                    ->color(static fn (string $state): string => self::statusColor($state))
                    ->icon(static fn (string $state): ?Heroicon => ScheduledTasksOverview::STATUS_STYLES[$state]['icon'] ?? null)
                    ->description(static function (MonitoredScheduledTask $monitoredScheduledTask, HasTable $livewire) use ($scheduledTaskMonitor, &$failuresOfShownTasks): ?string {
                        return match ($scheduledTaskMonitor->status($monitoredScheduledTask)) {
                            ScheduledTaskMonitor::STATUS_FAILED => Str::limit(
                                ($failuresOfShownTasks ??= self::lastFailureMessages(self::shownTasks($livewire)))[$monitoredScheduledTask->id]
                                    ?? TranslatedText::of('admin/scheduled-tasks.detail.problem.no_message'),
                                self::FAILURE_REASON_LIMIT,
                            ),
                            ScheduledTaskMonitor::STATUS_LATE => self::lateReason($scheduledTaskMonitor->lateSince($monitoredScheduledTask)),
                            default => null,
                        };
                    })
                    ->tooltip(static function (MonitoredScheduledTask $monitoredScheduledTask, string $state, HasTable $livewire) use (&$failuresOfShownTasks): ?string {
                        if ($state !== ScheduledTaskMonitor::STATUS_FAILED) {
                            return null;
                        }

                        $failuresOfShownTasks ??= self::lastFailureMessages(self::shownTasks($livewire));

                        return $failuresOfShownTasks[$monitoredScheduledTask->id] ?? null;
                    })
                    ->wrap()
                    ->extraAttributes(['class' => 'wrap-anywhere']),
                TextColumn::make('last_started_at')
                    ->label(TranslatedText::of('admin/scheduled-tasks.columns.last_run'))
                    ->since()
                    ->dateTimeTooltip($dateFormat)
                    ->description(static function (MonitoredScheduledTask $monitoredScheduledTask, HasTable $livewire) use ($scheduledTaskMonitor, &$runtimesOfShownTasks): ?string {
                        if (! self::finishedItsLastRun($monitoredScheduledTask)) {
                            return null;
                        }

                        $runtimesOfShownTasks ??= $scheduledTaskMonitor->lastRuntimesInSeconds(self::shownTasks($livewire));
                        $runtime = $runtimesOfShownTasks[$monitoredScheduledTask->id] ?? null;

                        return $runtime === null ? null : self::duration($runtime);
                    })
                    ->placeholder($never)
                    ->sortable()
                    ->visibleFrom('md'),
                TextColumn::make('next_run_at')
                    ->label(TranslatedText::of('admin/scheduled-tasks.columns.next_run_at'))
                    ->state(static fn (MonitoredScheduledTask $monitoredScheduledTask): ?string => $scheduledTaskMonitor->nextRunAt($monitoredScheduledTask)?->toIso8601String())
                    ->since()
                    ->dateTimeTooltip($dateFormat)
                    ->description(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => self::schedule($monitoredScheduledTask->cron_expression))
                    ->placeholder(TranslatedText::of('admin/scheduled-tasks.never_scheduled'))
                    ->visibleFrom('md'),
                TextColumn::make('type')
                    ->label(TranslatedText::of('admin/scheduled-tasks.columns.type'))
                    ->formatStateUsing(static fn (string $state): string => self::typeLabel($state))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_finished_at')
                    ->label(TranslatedText::of('admin/scheduled-tasks.columns.last_finished_at'))
                    ->dateTime($dateFormat)
                    ->placeholder($never)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_failed_at')
                    ->label(TranslatedText::of('admin/scheduled-tasks.columns.last_failed_at'))
                    ->dateTime($dateFormat)
                    ->placeholder($never)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(TranslatedText::of('admin/scheduled-tasks.filters.status'))
                    ->options(array_combine(
                        ScheduledTaskMonitor::STATUSES,
                        array_map(
                            static fn (string $status): string => TranslatedText::of("admin/scheduled-tasks.statuses.{$status}"),
                            ScheduledTaskMonitor::STATUSES,
                        ),
                    ))
                    ->query(static fn (Builder $query, array $data): Builder => \is_string($data['value'] ?? null) && $data['value'] !== ''
                        ? $query->whereKey(self::taskIdsWithStatus($scheduledTaskMonitor, $data['value']))
                        : $query),
                SelectFilter::make('type')
                    ->label(TranslatedText::of('admin/scheduled-tasks.filters.type'))
                    ->options(self::typesInUse(...)),
                SelectFilter::make('frequency')
                    ->label(TranslatedText::of('admin/scheduled-tasks.filters.frequency'))
                    ->options(array_combine(
                        array_column(ScheduledTaskFrequency::cases(), 'value'),
                        array_map(static fn (ScheduledTaskFrequency $scheduledTaskFrequency): string => $scheduledTaskFrequency->label(), ScheduledTaskFrequency::cases()),
                    ))
                    ->query(static function (Builder $query, array $data) use ($scheduledTaskMonitor): Builder {
                        $scheduledTaskFrequency = \is_string($data['value'] ?? null) ? ScheduledTaskFrequency::tryFrom($data['value']) : null;

                        return $scheduledTaskFrequency instanceof ScheduledTaskFrequency
                            ? $query->whereKey(self::taskIdsWhere(
                                static fn (MonitoredScheduledTask $monitoredScheduledTask): bool => $scheduledTaskMonitor->frequency($monitoredScheduledTask) === $scheduledTaskFrequency,
                            ))
                            : $query;
                    }),
                SelectFilter::make('last_run')
                    ->label(TranslatedText::of('admin/scheduled-tasks.filters.last_run'))
                    ->options(array_combine(
                        self::LAST_RUN_PERIODS,
                        array_map(
                            static fn (string $period): string => TranslatedText::of("admin/scheduled-tasks.filters.last_run_periods.{$period}"),
                            self::LAST_RUN_PERIODS,
                        ),
                    ))
                    ->query(static fn (Builder $query, array $data): Builder => self::filterByLastRun($query, $data['value'] ?? null)),
            ])
            ->filtersFormColumns(['sm' => 2])
            ->filtersFormWidth(Width::Large)
            ->recordActions([
                self::historyAction($scheduledTaskMonitor)
                    ->iconButton()
                    ->tooltip(TranslatedText::of('admin/scheduled-tasks.history.action')),
                RunScheduledTaskNowAction::make()
                    ->iconButton()
                    ->tooltip(TranslatedText::of('admin/scheduled-tasks.run_now.action')),
            ])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading(static fn (): string => TranslatedText::of('admin/scheduled-tasks.'.self::emptyStateKey().'.heading'))
            ->emptyStateDescription(static fn (): string => TranslatedText::of('admin/scheduled-tasks.'.self::emptyStateKey().'.description'));
    }

    /**
     * The task's name in the panel's language, from `admin/scheduled-tasks.tasks.*`, or its
     * stored name when it has none.
     */
    public static function taskLabel(MonitoredScheduledTask $monitoredScheduledTask): string
    {
        return self::translationOrFallback(
            'admin/scheduled-tasks.tasks.'.self::taskKey($monitoredScheduledTask),
            $monitoredScheduledTask->name,
        );
    }

    /**
     * What the task does in plain words, from `admin/scheduled-tasks.detail.descriptions.*`, or a
     * generic text for a task with none.
     */
    public static function taskDescription(MonitoredScheduledTask $monitoredScheduledTask): string
    {
        return self::translationOrFallback(
            'admin/scheduled-tasks.detail.descriptions.'.self::taskKey($monitoredScheduledTask),
            TranslatedText::of('admin/scheduled-tasks.detail.descriptions.generic'),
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
     * The cron expression in words for the usual schedules (every minute, every few minutes, hourly, daily
     * and one day a week), or the expression itself for any other.
     */
    public static function schedule(string $cronExpression): string
    {
        $fields = preg_split('/\s+/', trim($cronExpression));

        if ($fields === false || \count($fields) !== 5 || \array_slice($fields, 2, 2) !== ['*', '*']) {
            return $cronExpression;
        }

        [$minute, $hour] = $fields;
        $weekday = $fields[4];

        if ($weekday !== '*') {
            return preg_match('/^[0-7]$/', $weekday) === 1 && ctype_digit($minute) && ctype_digit($hour)
                ? TranslatedText::of(
                    'admin/scheduled-tasks.schedules.weekly_at.'.((int) $weekday % 7),
                    ['time' => \sprintf('%02d:%02d', (int) $hour, (int) $minute)],
                )
                : $cronExpression;
        }

        return match (true) {
            $minute === '*' && $hour === '*' => TranslatedText::of('admin/scheduled-tasks.schedules.every_minute'),
            preg_match('/^\*\/(\d+)$/', $minute, $everyMinutes) === 1 && $hour === '*' => TranslatedText::of(
                'admin/scheduled-tasks.schedules.every_minutes',
                ['minutes' => (int) $everyMinutes[1]],
            ),
            ctype_digit($minute) && $hour === '*' => TranslatedText::of(
                'admin/scheduled-tasks.schedules.hourly_at',
                ['minute' => \sprintf('%02d', (int) $minute)],
            ),
            ctype_digit($minute) && ctype_digit($hour) => TranslatedText::of(
                'admin/scheduled-tasks.schedules.daily_at',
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

            return TranslatedText::of('admin/scheduled-tasks.duration_seconds', [
                'seconds' => $formattedSeconds === false ? (string) round($seconds, 1) : $formattedSeconds,
            ]);
        }

        $wholeSeconds = (int) round($seconds);

        return TranslatedText::of('admin/scheduled-tasks.duration_minutes', [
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
        $dateFormat = TranslatedText::of('admin/scheduled-tasks.date_format');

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
                    'label' => TranslatedText::of("admin/scheduled-tasks.history.results.{$result}"),
                    'icon' => self::RESULT_ICONS[$result] ?? Heroicon::OutlinedClock,
                    'at' => $createdAt?->translatedFormat($dateFormat) ?? '',
                    'ago' => $createdAt?->diffForHumans() ?? '',
                    'duration' => is_numeric($runtime) && $result !== MonitoredScheduledTaskLogItem::TYPE_STARTING ? self::duration((float) $runtime) : null,
                    'memory' => is_numeric($memory) && (float) $memory > 0 ? self::formattedFileSize((float) $memory) : null,
                    'exitCode' => \is_int($exitCode) && $exitCode !== 0 ? $exitCode : null,
                    'error' => \is_string($error) && $error !== '' ? $error : null,
                    'manual' => ($meta[ScheduledTaskRunner::MANUAL_RUN_META_KEY] ?? false) === true,
                ];
            })
            ->all());
    }

    /**
     * The row action that opens the task's last runs in a slide-over.
     */
    private static function historyAction(ScheduledTaskMonitor $scheduledTaskMonitor): Action
    {
        return Action::make('history')
            ->label(TranslatedText::of('admin/scheduled-tasks.history.action'))
            ->icon(Heroicon::OutlinedQueueList)
            ->color('gray')
            ->slideOver()
            ->modalWidth('lg')
            ->modalHeading(static fn (MonitoredScheduledTask $record): string => TranslatedText::of(
                'admin/scheduled-tasks.history.heading',
                ['task' => self::taskLabel($record)],
            ))
            ->modalDescription(TranslatedText::of(
                'admin/scheduled-tasks.history.description',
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
     * The message of the task's last failed run, cut to a readable length, or null when the log has none.
     */
    public static function lastFailureMessage(MonitoredScheduledTask $monitoredScheduledTask): ?string
    {
        return self::lastFailureMessages([$monitoredScheduledTask])[$monitoredScheduledTask->id] ?? null;
    }

    /**
     * The message of the last failed run of each task, cut to a readable length, keyed by task id and read in one
     * query. A task whose last failure left no message is not in it.
     *
     * @param  list<MonitoredScheduledTask>  $monitoredScheduledTasks
     * @return array<int, string>
     */
    private static function lastFailureMessages(array $monitoredScheduledTasks): array
    {
        $lastFailures = MonitoredScheduledTaskLogItem::query()
            ->whereIn('id', MonitoredScheduledTaskLogItem::query()
                ->selectRaw('MAX(id)')
                ->whereIn('monitored_scheduled_task_id', array_column($monitoredScheduledTasks, 'id'))
                ->where('type', MonitoredScheduledTaskLogItem::TYPE_FAILED)
                ->groupBy('monitored_scheduled_task_id'))
            ->get();

        $messages = [];

        foreach ($lastFailures as $lastFailure) {
            $failureMessage = $lastFailure->meta['failure_message'] ?? null;

            if (\is_string($failureMessage) && $failureMessage !== '') {
                $messages[$lastFailure->monitored_scheduled_task_id] = Str::limit($failureMessage, self::FAILURE_MESSAGE_LIMIT);
            }
        }

        return $messages;
    }

    /**
     * When a late task should have run: only the time when it was today, and the date too otherwise.
     */
    private static function lateReason(?CarbonImmutable $lateSince): ?string
    {
        if (! $lateSince instanceof CarbonImmutable) {
            return null;
        }

        return $lateSince->isToday()
            ? TranslatedText::of('admin/scheduled-tasks.status_reasons.late_today', ['time' => $lateSince->format('H:i')])
            : TranslatedText::of('admin/scheduled-tasks.status_reasons.late', ['date' => $lateSince->translatedFormat(TranslatedText::of('admin/scheduled-tasks.date_format'))]);
    }

    /**
     * Whether the task's last run ended well, so the last recorded duration is the one of that run. The duration of
     * an older run must not appear next to a run that failed or is still going.
     */
    private static function finishedItsLastRun(MonitoredScheduledTask $monitoredScheduledTask): bool
    {
        $lastStartedAt = $monitoredScheduledTask->last_started_at;
        $lastFinishedAt = $monitoredScheduledTask->last_finished_at;

        return $lastStartedAt !== null
            && $lastFinishedAt !== null
            && $lastFinishedAt->greaterThanOrEqualTo($lastStartedAt)
            && ! ($monitoredScheduledTask->last_failed_at?->greaterThanOrEqualTo($lastStartedAt) ?? false);
    }

    /**
     * Order the failed tasks first, then the late ones and then the rest, by name within each group.
     *
     * @param  Builder<MonitoredScheduledTask>  $query
     * @return Builder<MonitoredScheduledTask>
     */
    private static function problemsFirst(Builder $query, ScheduledTaskMonitor $scheduledTaskMonitor): Builder
    {
        foreach ([ScheduledTaskMonitor::STATUS_FAILED, ScheduledTaskMonitor::STATUS_LATE] as $status) {
            $taskIds = self::taskIdsWithStatus($scheduledTaskMonitor, $status);

            if ($taskIds !== []) {
                $query->orderByRaw('id in ('.implode(', ', array_fill(0, \count($taskIds), '?')).') desc', $taskIds);
            }
        }

        return $query->orderBy('name');
    }

    /**
     * The ids of the tasks in the given status. The status depends on the schedule and the clock, so it is
     * worked out for each task instead of in SQL; the tasks are few.
     *
     * @return list<int>
     */
    private static function taskIdsWithStatus(ScheduledTaskMonitor $scheduledTaskMonitor, string $status): array
    {
        return self::taskIdsWhere(
            static fn (MonitoredScheduledTask $monitoredScheduledTask): bool => $scheduledTaskMonitor->status($monitoredScheduledTask) === $status,
        );
    }

    /**
     * The ids of the tasks that meet the given condition.
     *
     * @param  Closure(MonitoredScheduledTask): bool  $condition
     * @return list<int>
     */
    private static function taskIdsWhere(Closure $condition): array
    {
        $taskIds = MonitoredScheduledTask::query()
            ->get()
            ->filter($condition)
            ->map(static fn (MonitoredScheduledTask $monitoredScheduledTask): int => $monitoredScheduledTask->id)
            ->all();

        return array_values($taskIds);
    }

    /**
     * Keep the tasks whose last run started in the given period of `LAST_RUN_PERIODS`, or every task for any other.
     *
     * @param  Builder<MonitoredScheduledTask>  $query
     * @return Builder<MonitoredScheduledTask>
     */
    private static function filterByLastRun(Builder $query, mixed $period): Builder
    {
        return match ($period) {
            'last_24_hours' => $query->where('last_started_at', '>=', now()->subDay()),
            'last_7_days' => $query->where('last_started_at', '>=', now()->subWeek()),
            'older' => $query->where('last_started_at', '<', now()->subWeek()),
            'never' => $query->whereNull('last_started_at'),
            default => $query,
        };
    }

    /**
     * The types of the monitored tasks with their names, so the filter never offers a type without tasks.
     *
     * @return array<string, string>
     */
    private static function typesInUse(): array
    {
        $types = [];

        foreach (MonitoredScheduledTask::query()->distinct()->orderBy('type')->pluck('type') as $type) {
            if (\is_string($type) && $type !== '') {
                $types[$type] = self::typeLabel($type);
            }
        }

        return $types;
    }

    /**
     * The texts of the empty table: how to register the tasks when there is none, or that no task matches otherwise.
     */
    private static function emptyStateKey(): string
    {
        return MonitoredScheduledTask::query()->exists() ? 'no_matches' : 'empty_state';
    }

    /**
     * The name of a type of task, or the type itself when it has no translation.
     */
    public static function typeLabel(string $type): string
    {
        return self::translationOrFallback("admin/scheduled-tasks.types.{$type}", $type);
    }

    private static function translationOrFallback(string $translationKey, string $fallback): string
    {
        return Lang::has($translationKey) ? TranslatedText::of($translationKey) : $fallback;
    }
}
