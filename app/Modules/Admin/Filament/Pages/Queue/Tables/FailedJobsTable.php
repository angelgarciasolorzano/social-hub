<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Queue\Tables;

use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Filament\Pages\Queue\Actions\ForgetFailedJobAction;
use App\Modules\Admin\Filament\Pages\Queue\Actions\RetryFailedJobAction;
use App\Modules\Admin\Filament\Pages\Queue\Pages\ViewFailedJob;
use App\Modules\Admin\Models\FailedJob;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * The failed jobs of the queue page, newest first: the job, its queue and connection, when it failed and the first
 * line of its error. The job's name is read from the payload's `displayName` key only, both to show and to search or
 * filter, so the serialized job is never shown nor searchable. Its heading carries a red warning icon.
 */
class FailedJobsTable
{
    use HasDashboardHeadingIcon;

    private const int EXCEPTION_LIMIT = 120;

    /**
     * The periods of the period filter, keyed by their translation, with how far back each one reaches; null for all.
     *
     * @var array<string, int|null>
     */
    private const array PERIOD_HOURS = [
        'day' => 24,
        'week' => 24 * 7,
        'all' => null,
    ];

    /**
     * The table's heading: its translated text after a warning icon in the danger color.
     */
    public static function heading(): HtmlString
    {
        return self::dashboardHeading(
            TranslatedText::of('admin/queue.failed_jobs.heading'),
            Heroicon::OutlinedExclamationTriangle,
            'danger',
        );
    }

    public static function configure(Table $table): Table
    {
        $dateFormat = TranslatedText::of('admin/queue.date_format');

        return $table
            ->query(FailedJob::query())
            ->heading(self::heading())
            ->description(TranslatedText::of('admin/queue.failed_jobs.description'))
            ->defaultSort('failed_at', 'desc')
            ->recordUrl(static fn (FailedJob $failedJob): string => ViewFailedJob::getUrl(['job' => $failedJob->uuid]))
            ->columns([
                TextColumn::make('job')
                    ->label(TranslatedText::of('admin/queue.failed_jobs.columns.job'))
                    ->state(static fn (FailedJob $failedJob): string => self::jobLabel($failedJob))
                    ->description(static fn (FailedJob $failedJob): ?string => self::jobNamespace($failedJob))
                    ->tooltip(static fn (FailedJob $failedJob): ?string => $failedJob->jobName())
                    ->icon(Heroicon::OutlinedCube)
                    ->iconColor('gray')
                    ->weight('medium')
                    ->searchable(query: static fn (Builder $query, string $search): Builder => self::searchJobName($query, $search)),
                TextColumn::make('queue')
                    ->label(TranslatedText::of('admin/queue.failed_jobs.columns.queue'))
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('connection')
                    ->label(TranslatedText::of('admin/queue.failed_jobs.columns.connection'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('failed_at')
                    ->label(TranslatedText::of('admin/queue.failed_jobs.columns.failed_at'))
                    ->since()
                    ->dateTimeTooltip($dateFormat)
                    ->sortable(),
                TextColumn::make('exception')
                    ->label(TranslatedText::of('admin/queue.failed_jobs.columns.exception'))
                    ->state(static fn (FailedJob $failedJob): string => $failedJob->exceptionMessage())
                    ->limit(self::EXCEPTION_LIMIT)
                    ->tooltip(static fn (FailedJob $failedJob): string => $failedJob->exceptionMessage())
                    ->color('danger')
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('queue')
                    ->label(TranslatedText::of('admin/queue.failed_jobs.filters.queue'))
                    ->options(static fn (): array => self::queueOptions()),
                SelectFilter::make('job')
                    ->label(TranslatedText::of('admin/queue.failed_jobs.filters.job'))
                    ->options(static fn (): array => self::jobOptions())
                    ->query(static fn (Builder $query, array $data): Builder => self::filterByJob($query, $data['value'] ?? null)),
                SelectFilter::make('period')
                    ->label(TranslatedText::of('admin/queue.failed_jobs.filters.period'))
                    ->options(array_combine(
                        array_keys(self::PERIOD_HOURS),
                        array_map(
                            static fn (string $period): string => TranslatedText::of("admin/queue.failed_jobs.filters.periods.{$period}"),
                            array_keys(self::PERIOD_HOURS),
                        ),
                    ))
                    ->query(static fn (Builder $query, array $data): Builder => self::filterByPeriod($query, $data['value'] ?? null)),
            ])
            ->recordActions([
                RetryFailedJobAction::make(),
                ForgetFailedJobAction::make(),
            ])
            ->toolbarActions([
                RetryFailedJobAction::bulk(),
                ForgetFailedJobAction::bulk(),
            ])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle)
            ->emptyStateHeading(TranslatedText::of('admin/queue.failed_jobs.empty_heading'))
            ->emptyStateDescription(TranslatedText::of('admin/queue.failed_jobs.empty_description'));
    }

    /**
     * The job's class without its namespace, or "Unknown job" when the payload does not name it.
     */
    public static function jobLabel(FailedJob $failedJob): string
    {
        $jobName = $failedJob->jobName();

        return $jobName === null ? TranslatedText::of('admin/queue.unknown_job') : class_basename($jobName);
    }

    /**
     * The namespace of the job's class, shown under its name; null for a job without one.
     */
    private static function jobNamespace(FailedJob $failedJob): ?string
    {
        $jobName = $failedJob->jobName();

        return $jobName !== null && str_contains($jobName, '\\') ? Str::beforeLast($jobName, '\\') : null;
    }

    /**
     * The queues that have failed jobs.
     *
     * @return array<string, string>
     */
    private static function queueOptions(): array
    {
        /** @var list<string> $queues */
        $queues = FailedJob::query()->distinct()->orderBy('queue')->pluck('queue')->all();

        return array_combine($queues, $queues);
    }

    /**
     * The jobs that failed, by the class the payload names, labeled without their namespace.
     *
     * @return array<string, string>
     */
    private static function jobOptions(): array
    {
        $jobNames = FailedJob::failedJobNames();

        return array_combine($jobNames, array_map(class_basename(...), $jobNames));
    }

    /**
     * @param  Builder<FailedJob>  $query
     * @return Builder<FailedJob>
     */
    private static function searchJobName(Builder $query, string $search): Builder
    {
        return $query->jobNameContains($search);
    }

    /**
     * Keep the jobs of the selected class; every job when none is selected.
     *
     * @param  Builder<FailedJob>  $query
     * @return Builder<FailedJob>
     */
    private static function filterByJob(Builder $query, mixed $jobName): Builder
    {
        return \is_string($jobName) && $jobName !== '' ? $query->namedJob($jobName) : $query;
    }

    /**
     * Keep the jobs that failed in the selected period; every job for 'all' or any other value.
     *
     * @param  Builder<FailedJob>  $query
     * @return Builder<FailedJob>
     */
    private static function filterByPeriod(Builder $query, mixed $period): Builder
    {
        $hours = \is_string($period) ? self::PERIOD_HOURS[$period] ?? null : null;

        return $hours === null ? $query : $query->failedSince(CarbonImmutable::now()->subHours($hours));
    }
}
