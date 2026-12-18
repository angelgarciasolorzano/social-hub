<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringReports\Tables;

use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Actions\DeleteReportAction;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Actions\DownloadReportAction;
use App\Modules\Admin\Models\MonitoringReport;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

/**
 * The monitoring reports of every administrator, newest first. While one is still being generated, the table
 * refreshes itself so that it shows when it is ready.
 */
class MonitoringReportsTable
{
    private const string POLLING_INTERVAL = '5s';

    public static function configure(Table $table): Table
    {
        $dateFormat = TranslatedText::of('admin/monitoring.reports.date_format');

        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('requestedBy'))
            ->defaultSort(static fn (Builder $query): Builder => $query->latest()->orderByDesc('id'))
            ->poll(static fn (): ?string => self::hasPendingReports() ? self::POLLING_INTERVAL : null)
            ->columns([
                TextColumn::make('type')
                    ->label(TranslatedText::of('admin/monitoring.reports.columns.type'))
                    ->state(static fn (MonitoringReport $monitoringReport): string => $monitoringReport->name())
                    ->weight('medium')
                    ->wrap(),
                TextColumn::make('period_days')
                    ->label(TranslatedText::of('admin/monitoring.reports.columns.period'))
                    ->formatStateUsing(static fn (int $state): string => trans_choice('admin/monitoring.reports.period_days', $state)),
                TextColumn::make('status')
                    ->label(TranslatedText::of('admin/monitoring.reports.columns.status'))
                    ->badge()
                    ->formatStateUsing(static fn (MonitoringReportStatus $state): string => $state->label())
                    ->color(static fn (MonitoringReportStatus $state): string => self::statusColor($state)),
                TextColumn::make('size')
                    ->label(TranslatedText::of('admin/monitoring.reports.columns.size'))
                    ->formatStateUsing(static fn (int $state): string => Number::fileSize($state, maxPrecision: 1))
                    ->toggleable(),
                TextColumn::make('requested_by')
                    ->label(TranslatedText::of('admin/monitoring.reports.columns.requested_by'))
                    ->state(static fn (MonitoringReport $monitoringReport): string => $monitoringReport->requestedBy->name ?? TranslatedText::of('admin/common.deleted_user')),
                TextColumn::make('created_at')
                    ->label(TranslatedText::of('admin/monitoring.reports.columns.requested_at'))
                    ->since()
                    ->dateTimeTooltip($dateFormat)
                    ->sortable(),
                TextColumn::make('deleted_at')
                    ->label(TranslatedText::of('admin/monitoring.reports.columns.deleted_at'))
                    ->state(static fn (MonitoringReport $monitoringReport): ?CarbonImmutable => $monitoringReport->created_at?->addDays(MonitoringReport::RETENTION_DAYS))
                    ->since()
                    ->dateTimeTooltip($dateFormat)
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(TranslatedText::of('admin/monitoring.reports.filters.type'))
                    ->options(self::options(MonitoringReportType::cases())),
                SelectFilter::make('status')
                    ->label(TranslatedText::of('admin/monitoring.reports.filters.status'))
                    ->options(self::options(MonitoringReportStatus::cases())),
            ])
            ->recordActions([
                DownloadReportAction::make(),
                DeleteReportAction::make(),
            ])
            ->toolbarActions([])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->emptyStateIcon(Heroicon::OutlinedDocumentChartBar)
            ->emptyStateHeading(TranslatedText::of('admin/monitoring.reports.empty_heading'))
            ->emptyStateDescription(TranslatedText::of('admin/monitoring.reports.empty_description'));
    }

    public static function statusColor(MonitoringReportStatus $monitoringReportStatus): string
    {
        return match ($monitoringReportStatus) {
            MonitoringReportStatus::Pending => 'info',
            MonitoringReportStatus::Ready => 'success',
            MonitoringReportStatus::Failed => 'danger',
        };
    }

    private static function hasPendingReports(): bool
    {
        return MonitoringReport::query()->where('status', MonitoringReportStatus::Pending)->exists();
    }

    /**
     * The options of a select filter: the translated name of each case by its value.
     *
     * @param  list<MonitoringReportType|MonitoringReportStatus>  $cases
     * @return array<string, string>
     */
    private static function options(array $cases): array
    {
        $options = [];

        foreach ($cases as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
