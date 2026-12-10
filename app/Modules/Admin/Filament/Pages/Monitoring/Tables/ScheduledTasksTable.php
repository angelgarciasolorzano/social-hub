<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Monitoring\Tables;

use App\Support\Translation\TranslatedText;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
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
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('type')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.type')),
                TextColumn::make('cron_expression')
                    ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.columns.cron_expression'))
                    ->fontFamily('mono'),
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
}
