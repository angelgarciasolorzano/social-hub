<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\FormatsLocalizedNumbers;
use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\Admin\Services\ScheduledTaskRunner;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\TextSize;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Override;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

/**
 * The full run history of one scheduled task on its detail page, newest first and paginated: the result with the
 * error of a failed run under it, the time, the duration, memory and exit code the log recorded, and whether the
 * scheduler or an administrator ran it.
 * A start is only listed while its run is still going, so an ended run shows once. 'View output' opens the output
 * the log kept, as escaped text. The task id is locked and the task is read again on every request.
 */
class ScheduledTaskRunsTable extends TableWidget
{
    use FormatsLocalizedNumbers;
    use HasDashboardHeadingIcon;

    private const int ERROR_LIMIT = 80;

    /**
     * The result types the filter offers, in the order it lists them.
     *
     * @var list<string>
     */
    private const array RESULTS = [
        MonitoredScheduledTaskLogItem::TYPE_FINISHED,
        MonitoredScheduledTaskLogItem::TYPE_FAILED,
        MonitoredScheduledTaskLogItem::TYPE_SKIPPED,
        MonitoredScheduledTaskLogItem::TYPE_STARTING,
    ];

    /**
     * The badge color of each result.
     *
     * @var array<string, string>
     */
    private const array RESULT_COLORS = [
        MonitoredScheduledTaskLogItem::TYPE_FINISHED => 'success',
        MonitoredScheduledTaskLogItem::TYPE_FAILED => 'danger',
        MonitoredScheduledTaskLogItem::TYPE_SKIPPED => 'gray',
        MonitoredScheduledTaskLogItem::TYPE_STARTING => 'info',
    ];

    /**
     * The duration ranges the filter offers, each from its first second up to, but not including, its last one.
     *
     * @var array<string, array{int, int|null}>
     */
    private const array DURATION_RANGES = [
        'under_1_second' => [0, 1],
        'under_10_seconds' => [1, 10],
        'under_1_minute' => [10, 60],
        'over_1_minute' => [60, null],
    ];

    private const string ORIGIN_SCHEDULED = 'scheduled';

    private const string ORIGIN_MANUAL = 'manual';

    private const string OUTPUT_KEPT = 'kept';

    private const string OUTPUT_EMPTY = 'empty';

    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Locked]
    public int $taskId;

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    #[Override]
    public function table(Table $table): Table
    {
        $dateFormat = TranslatedText::of('admin/scheduled-tasks.date_format');

        /** @var array<int, string>|null $administratorNames */
        $administratorNames = null;

        return $table
            ->heading(self::dashboardHeading(
                TranslatedText::of('admin/scheduled-tasks.detail.runs_table.heading'),
                Heroicon::OutlinedQueueList,
            ))
            ->description(TranslatedText::of('admin/scheduled-tasks.detail.runs_table.description'))
            ->query(fn (): Builder => $this->runsQuery())
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('type')
                    ->label(TranslatedText::of('admin/scheduled-tasks.detail.runs_table.columns.result'))
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => TranslatedText::of("admin/scheduled-tasks.history.results.{$state}"))
                    ->color(static fn (string $state): string => self::RESULT_COLORS[$state] ?? 'gray')
                    ->description(static function (MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): ?string {
                        $failureMessage = self::failureMessage($monitoredScheduledTaskLogItem);

                        return $failureMessage === null ? null : Str::limit($failureMessage, self::ERROR_LIMIT);
                    })
                    ->tooltip(static fn (MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): ?string => self::failureMessage($monitoredScheduledTaskLogItem))
                    ->wrap()
                    ->width('40%'),
                TextColumn::make('created_at')
                    ->label(TranslatedText::of('admin/scheduled-tasks.detail.runs_table.columns.date'))
                    ->dateTime($dateFormat)
                    ->description(static fn (MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): string => $monitoredScheduledTaskLogItem->created_at?->diffForHumans() ?? ''),
                TextColumn::make('duration')
                    ->label(TranslatedText::of('admin/scheduled-tasks.detail.runs_table.columns.duration'))
                    ->state(static function (MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): ?string {
                        $runtime = $monitoredScheduledTaskLogItem->meta['runtime'] ?? null;

                        return is_numeric($runtime) && $monitoredScheduledTaskLogItem->type !== MonitoredScheduledTaskLogItem::TYPE_STARTING
                            ? ScheduledTasksTable::duration((float) $runtime)
                            : null;
                    })
                    ->placeholder('—'),
                TextColumn::make('memory')
                    ->label(TranslatedText::of('admin/scheduled-tasks.detail.runs_table.columns.memory'))
                    ->state(static function (MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): ?string {
                        $memory = $monitoredScheduledTaskLogItem->meta['memory'] ?? null;

                        return is_numeric($memory) && (float) $memory > 0 ? self::formattedFileSize((float) $memory) : null;
                    })
                    ->placeholder('—'),
                TextColumn::make('exit_code')
                    ->label(TranslatedText::of('admin/scheduled-tasks.detail.runs_table.columns.exit_code'))
                    ->state(static function (MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): ?int {
                        $exitCode = $monitoredScheduledTaskLogItem->meta['exit_code'] ?? null;

                        return \is_int($exitCode) && $exitCode !== 0 ? $exitCode : null;
                    })
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('origin')
                    ->label(TranslatedText::of('admin/scheduled-tasks.detail.runs_table.columns.origin'))
                    ->state(static function (MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem, HasTable $livewire) use (&$administratorNames): string {
                        if (! self::isManualRun($monitoredScheduledTaskLogItem)) {
                            return TranslatedText::of('admin/scheduled-tasks.detail.runs_table.origins.scheduled');
                        }

                        $administratorNames ??= self::administratorNames($livewire);
                        $administratorId = $monitoredScheduledTaskLogItem->meta[ScheduledTaskRunner::MANUAL_RUN_USER_META_KEY] ?? null;
                        $administratorName = \is_int($administratorId) ? ($administratorNames[$administratorId] ?? null) : null;

                        return TranslatedText::of('admin/scheduled-tasks.detail.runs_table.run_by', [
                            'name' => $administratorName ?? TranslatedText::of('admin/scheduled-tasks.detail.runs_table.unknown'),
                        ]);
                    })
                    ->icon(static fn (MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): Heroicon => self::isManualRun($monitoredScheduledTaskLogItem)
                        ? Heroicon::OutlinedUser
                        : Heroicon::OutlinedClock)
                    ->iconColor('gray')
                    ->color('gray')
                    ->size(TextSize::ExtraSmall),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(TranslatedText::of('admin/scheduled-tasks.detail.runs_table.filters.result'))
                    ->options(array_combine(self::RESULTS, array_map(
                        static fn (string $result): string => TranslatedText::of("admin/scheduled-tasks.history.results.{$result}"),
                        self::RESULTS,
                    ))),
                SelectFilter::make('origin')
                    ->label(TranslatedText::of('admin/scheduled-tasks.detail.runs_table.filters.origin'))
                    ->options([
                        self::ORIGIN_SCHEDULED => TranslatedText::of('admin/scheduled-tasks.detail.runs_table.origins.scheduled'),
                        self::ORIGIN_MANUAL => TranslatedText::of('admin/scheduled-tasks.detail.runs_table.origins.manual'),
                    ])
                    ->query($this->filterByOrigin(...)),
                SelectFilter::make('duration')
                    ->label(TranslatedText::of('admin/scheduled-tasks.detail.runs_table.filters.duration'))
                    ->options(array_combine(array_keys(self::DURATION_RANGES), array_map(
                        static fn (string $range): string => TranslatedText::of("admin/scheduled-tasks.detail.runs_table.filters.durations.{$range}"),
                        array_keys(self::DURATION_RANGES),
                    )))
                    ->query($this->filterByDuration(...)),
                SelectFilter::make('output')
                    ->label(TranslatedText::of('admin/scheduled-tasks.detail.runs_table.filters.output'))
                    ->options([
                        self::OUTPUT_KEPT => TranslatedText::of('admin/scheduled-tasks.detail.runs_table.filters.outputs.kept'),
                        self::OUTPUT_EMPTY => TranslatedText::of('admin/scheduled-tasks.detail.runs_table.filters.outputs.empty'),
                    ])
                    ->query($this->filterByOutput(...)),
                Filter::make('created_at')
                    ->form([
                        DatePicker::make('created_from')->label(TranslatedText::of('admin/common.filters.from')),
                        DatePicker::make('created_until')->label(TranslatedText::of('admin/common.filters.until')),
                    ])
                    ->columns(['sm' => 2])
                    ->columnSpanFull()
                    ->query($this->filterByDate(...))
                    ->indicateUsing($this->dateIndicators(...)),
            ])
            ->filtersFormColumns(['sm' => 2])
            ->filtersFormWidth(Width::Large)
            ->recordActions([
                Action::make('output')
                    ->label(TranslatedText::of('admin/scheduled-tasks.detail.output.action'))
                    ->icon(Heroicon::OutlinedCommandLine)
                    ->iconButton()
                    ->tooltip(TranslatedText::of('admin/scheduled-tasks.detail.output.action'))
                    ->color('gray')
                    ->visible(static fn (MonitoredScheduledTaskLogItem $record): bool => self::output($record) !== null)
                    ->slideOver()
                    ->modalWidth('3xl')
                    ->modalHeading(static fn (MonitoredScheduledTaskLogItem $record): string => TranslatedText::of(
                        'admin/scheduled-tasks.detail.output.heading',
                        ['date' => $record->created_at?->translatedFormat($dateFormat) ?? ''],
                    ))
                    ->modalContent(static fn (MonitoredScheduledTaskLogItem $record): View => view('admin::filament.scheduled-tasks.scheduled-task-run-output', [
                        'output' => self::output($record) ?? '',
                        'isTruncated' => ($record->meta[ScheduledTaskMonitor::OUTPUT_TRUNCATED_META_KEY] ?? false) === true,
                        'outputLimit' => self::formattedNumber(ScheduledTaskMonitor::OUTPUT_LIMIT),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(TranslatedText::of('admin/scheduled-tasks.detail.output.close')),
            ])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->emptyStateHeading(fn (): string => TranslatedText::of($this->runsQuery()->exists()
                ? 'admin/scheduled-tasks.detail.runs_table.no_matches'
                : 'admin/scheduled-tasks.detail.runs_table.empty'))
            ->emptyStateIcon(Heroicon::OutlinedClock);
    }

    /**
     * The task's log items, a start left out once a later entry ended its run: only the latest entry may be a start.
     *
     * @return Builder<MonitoredScheduledTaskLogItem>
     */
    private function runsQuery(): Builder
    {
        $monitoredScheduledTask = MonitoredScheduledTask::query()->findOrFail($this->taskId);

        $latestLogItemId = MonitoredScheduledTaskLogItem::query()
            ->where('monitored_scheduled_task_id', $monitoredScheduledTask->id)
            ->max('id');

        return MonitoredScheduledTaskLogItem::query()
            ->where('monitored_scheduled_task_id', $monitoredScheduledTask->id)
            ->where(static fn (Builder $runs): Builder => $runs
                ->where('type', '!=', MonitoredScheduledTaskLogItem::TYPE_STARTING)
                ->orWhere('id', $latestLogItemId));
    }

    /**
     * The runs of the chosen origin: the manual runs carry `MANUAL_RUN_META_KEY`, the scheduler's runs do not. The
     * JSON path goes through the base query, which takes it as a column.
     *
     * @param  Builder<MonitoredScheduledTaskLogItem>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<MonitoredScheduledTaskLogItem>
     */
    private function filterByOrigin(Builder $query, array $data): Builder
    {
        $manualRunPath = 'meta->'.ScheduledTaskRunner::MANUAL_RUN_META_KEY;
        $builder = $query->getQuery();

        match ($data['value'] ?? null) {
            self::ORIGIN_MANUAL => $builder->where($manualRunPath, true),
            self::ORIGIN_SCHEDULED => $builder->where(static fn (QueryBuilder $scheduledRuns): QueryBuilder => $scheduledRuns
                ->whereNull($manualRunPath)
                ->orWhere($manualRunPath, false)),
            default => null,
        };

        return $query;
    }

    /**
     * The ended runs whose recorded duration is in the chosen range.
     *
     * @param  Builder<MonitoredScheduledTaskLogItem>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<MonitoredScheduledTaskLogItem>
     */
    private function filterByDuration(Builder $query, array $data): Builder
    {
        $range = \is_string($data['value'] ?? null) ? (self::DURATION_RANGES[$data['value']] ?? null) : null;

        if ($range === null) {
            return $query;
        }

        [$fromSecond, $untilSecond] = $range;
        $builder = $query->getQuery()
            ->where('type', '!=', MonitoredScheduledTaskLogItem::TYPE_STARTING)
            ->where('meta->runtime', '>=', $fromSecond);

        if ($untilSecond !== null) {
            $builder->where('meta->runtime', '<', $untilSecond);
        }

        return $query;
    }

    /**
     * The runs that kept an output, which 'View output' opens, or the ones that did not.
     *
     * @param  Builder<MonitoredScheduledTaskLogItem>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<MonitoredScheduledTaskLogItem>
     */
    private function filterByOutput(Builder $query, array $data): Builder
    {
        $builder = $query->getQuery();

        match ($data['value'] ?? null) {
            self::OUTPUT_KEPT => $builder->whereNotNull('meta->output')->where('meta->output', '!=', ''),
            self::OUTPUT_EMPTY => $builder->where(static fn (QueryBuilder $runsWithoutOutput): QueryBuilder => $runsWithoutOutput
                ->whereNull('meta->output')
                ->orWhere('meta->output', '')),
            default => null,
        };

        return $query;
    }

    /**
     * The runs between the two chosen days, both included; either may be empty.
     *
     * @param  Builder<MonitoredScheduledTaskLogItem>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<MonitoredScheduledTaskLogItem>
     */
    private function filterByDate(Builder $query, array $data): Builder
    {
        foreach (['created_from' => '>=', 'created_until' => '<='] as $field => $operator) {
            $date = $data[$field] ?? null;

            if (\is_string($date) && $date !== '') {
                $query->whereDate('created_at', $operator, $date);
            }
        }

        return $query;
    }

    /**
     * The chosen days next to the other active filters.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function dateIndicators(array $data): array
    {
        $indicators = [];

        foreach (['created_from' => 'from', 'created_until' => 'until'] as $field => $translationKey) {
            $date = $data[$field] ?? null;

            if (\is_string($date) && $date !== '') {
                $indicators[] = TranslatedText::of("admin/common.filters.{$translationKey}").': '
                    .CarbonImmutable::parse($date)->translatedFormat(TranslatedText::of('admin/scheduled-tasks.detail.runs_table.filters.date_format'));
            }
        }

        return $indicators;
    }

    private static function isManualRun(MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): bool
    {
        return ($monitoredScheduledTaskLogItem->meta[ScheduledTaskRunner::MANUAL_RUN_META_KEY] ?? false) === true;
    }

    private static function failureMessage(MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): ?string
    {
        $failureMessage = $monitoredScheduledTaskLogItem->meta['failure_message'] ?? null;

        return \is_string($failureMessage) && $failureMessage !== '' ? $failureMessage : null;
    }

    /**
     * The output the log kept of the run, or null when it kept none.
     */
    private static function output(MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): ?string
    {
        $output = $monitoredScheduledTaskLogItem->meta['output'] ?? null;

        return \is_string($output) && trim($output) !== '' ? $output : null;
    }

    /**
     * The names of the administrators who ran the manual runs on the table's current page, by id, in one query. An
     * administrator deleted since is not among them.
     *
     * @return array<int, string>
     */
    private static function administratorNames(HasTable $livewire): array
    {
        $records = $livewire->getTableRecords();
        $logItems = $records instanceof Collection ? $records->all() : $records->items();

        $administratorIds = array_values(array_unique(array_filter(array_map(
            static fn (mixed $logItem): mixed => $logItem instanceof MonitoredScheduledTaskLogItem
                ? ($logItem->meta[ScheduledTaskRunner::MANUAL_RUN_USER_META_KEY] ?? null)
                : null,
            $logItems,
        ), \is_int(...))));

        if ($administratorIds === []) {
            return [];
        }

        /** @var array<int, string> $administratorNames */
        $administratorNames = User::query()->whereKey($administratorIds)->pluck('name', 'id')->all();

        return $administratorNames;
    }
}
