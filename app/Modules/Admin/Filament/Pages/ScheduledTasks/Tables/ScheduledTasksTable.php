<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables;

use App\Support\Translation\TranslatedText;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

class ScheduledTasksTable
{
    public static function configure(Table $table): Table
    {
        $dateFormat = TranslatedText::of('admin/monitoring.scheduled_tasks.date_format');
        $never = TranslatedText::of('admin/monitoring.scheduled_tasks.never');

        return $table
            ->query(MonitoredScheduledTask::query())
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.name'))
                    ->formatStateUsing(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => self::taskLabel($monitoredScheduledTask))
                    ->description(static fn (MonitoredScheduledTask $monitoredScheduledTask): ?string => self::taskLabel($monitoredScheduledTask) === $monitoredScheduledTask->name
                        ? null
                        : Str::limit($monitoredScheduledTask->name, 60))
                    ->tooltip(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => $monitoredScheduledTask->name)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.type'))
                    ->formatStateUsing(static fn (string $state): string => self::translationOrFallback("admin/monitoring.scheduled_tasks.types.{$state}", $state)),
                TextColumn::make('cron_expression')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.cron_expression'))
                    ->formatStateUsing(static fn (string $state): string => self::schedule($state))
                    ->tooltip(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => $monitoredScheduledTask->cron_expression),
                TextColumn::make('last_started_at')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.last_started_at'))
                    ->dateTime($dateFormat)
                    ->placeholder($never)
                    ->sortable(),
                TextColumn::make('last_finished_at')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.last_finished_at'))
                    ->dateTime($dateFormat)
                    ->placeholder($never)
                    ->sortable(),
                TextColumn::make('last_failed_at')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.last_failed_at'))
                    ->dateTime($dateFormat)
                    ->placeholder($never)
                    ->sortable(),
                TextColumn::make('status')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.status'))
                    ->badge()
                    ->state(static fn (MonitoredScheduledTask $monitoredScheduledTask): string => self::status($monitoredScheduledTask))
                    ->formatStateUsing(static fn (string $state): string => TranslatedText::of("admin/monitoring.scheduled_tasks.statuses.{$state}"))
                    ->color(static fn (string $state): string => match ($state) {
                        'finished' => 'success',
                        'failed' => 'danger',
                        'running' => 'info',
                        default => 'gray',
                    }),
            ])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading(TranslatedText::of('admin/monitoring.scheduled_tasks.empty_state.heading'))
            ->emptyStateDescription(TranslatedText::of('admin/monitoring.scheduled_tasks.empty_state.description'));
    }

    /**
     * The state of the task's last run, from the most recent of its start, finish and failure times:
     * `never_ran`, `running` (started after the last finish or failure), `failed` or `finished`.
     */
    public static function status(MonitoredScheduledTask $monitoredScheduledTask): string
    {
        $lastStartedAt = $monitoredScheduledTask->last_started_at;
        $lastFinishedAt = $monitoredScheduledTask->last_finished_at;
        $lastFailedAt = $monitoredScheduledTask->last_failed_at;

        if ($lastStartedAt === null) {
            return 'never_ran';
        }

        $lastEndedAt = max($lastFinishedAt, $lastFailedAt);

        if ($lastEndedAt === null || $lastStartedAt->greaterThan($lastEndedAt)) {
            return 'running';
        }

        return $lastFailedAt !== null && $lastFailedAt->greaterThanOrEqualTo($lastEndedAt) ? 'failed' : 'finished';
    }

    /**
     * The task's name in the panel's language, from `admin/monitoring.scheduled_tasks.tasks.*`, or its
     * stored name when it has none. The key is the stored name without arguments, in snake case: a task
     * scheduled with `monitorName('database-backup')` is `database_backup` and `activity-log:purge` is
     * `activity_log_purge`.
     */
    public static function taskLabel(MonitoredScheduledTask $monitoredScheduledTask): string
    {
        $taskName = $monitoredScheduledTask->name;
        $translationKey = Str::of($taskName)->before(' ')->replace([':', '-'], '_')->lower()->toString();

        return self::translationOrFallback("admin/monitoring.scheduled_tasks.tasks.{$translationKey}", $taskName);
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

    private static function translationOrFallback(string $translationKey, string $fallback): string
    {
        return Lang::has($translationKey) ? TranslatedText::of($translationKey) : $fallback;
    }
}
