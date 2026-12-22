<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringReports\Tables;

use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Actions\DeleteReportAction;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Actions\DownloadReportAction;
use App\Modules\Admin\Models\MonitoringReport;
use App\Support\Translation\TranslatedText;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

/**
 * The monitoring reports of every administrator, newest first, each one drawn as a document: the icon of its type,
 * its name, its status and a line with its period, size, who asked for it and when it is deleted. While one is still
 * being generated, the table says so and refreshes itself so that it shows when it is ready.
 *
 * @phpstan-type ReportDocument array{icon: Heroicon, name: string, status: array{label: string, color: string, icon: Heroicon, spins: bool}, details: list<string>, notice: string|null, isFailed: bool}
 */
class MonitoringReportsTable
{
    private const string POLLING_INTERVAL = '5s';

    /**
     * The icon of each type of report.
     *
     * @var array<string, Heroicon>
     */
    private const array TYPE_ICONS = [
        'system' => Heroicon::OutlinedServerStack,
        'incidents' => Heroicon::OutlinedExclamationTriangle,
        'health_check' => Heroicon::OutlinedHeart,
        'scheduled_task' => Heroicon::OutlinedClock,
    ];

    public static function configure(Table $table): Table
    {
        $dateFormat = TranslatedText::of('admin/reports.date_format');

        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('requestedBy'))
            ->defaultSort(static fn (Builder $query): Builder => $query->latest()->orderByDesc('id'))
            ->poll(static fn (): ?string => self::hasPendingReports() ? self::POLLING_INTERVAL : null)
            ->heading(static fn (): ?string => self::heading())
            ->description(static fn (): ?string => self::hasPendingReports() ? TranslatedText::of('admin/reports.list.refreshing') : null)
            ->columns([
                Stack::make([
                    ViewColumn::make('document')
                        ->label(TranslatedText::of('admin/reports.columns.type'))
                        ->view('admin::filament.reports.report-document')
                        ->tooltip(static fn (MonitoringReport $monitoringReport): ?string => $monitoringReport->created_at?->translatedFormat($dateFormat)),
                ]),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(TranslatedText::of('admin/reports.filters.type'))
                    ->options(self::options(MonitoringReportType::cases())),
                SelectFilter::make('status')
                    ->label(TranslatedText::of('admin/reports.filters.status'))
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
            ->emptyStateHeading(TranslatedText::of('admin/reports.empty_heading'))
            ->emptyStateDescription(TranslatedText::of('admin/reports.empty_description'));
    }

    public static function statusColor(MonitoringReportStatus $monitoringReportStatus): string
    {
        return match ($monitoringReportStatus) {
            MonitoringReportStatus::Pending => 'info',
            MonitoringReportStatus::Ready => 'success',
            MonitoringReportStatus::Failed => 'danger',
        };
    }

    /**
     * What the view of a row draws: the icon of the type, the name, the status, the details line and, while it is
     * being generated or after it failed, what that means.
     *
     * @return ReportDocument
     */
    public static function document(MonitoringReport $monitoringReport): array
    {
        $status = $monitoringReport->status;
        $requestedAt = $monitoringReport->created_at?->diffForHumans() ?? '';
        $details = [trans_choice('admin/reports.period_days', $monitoringReport->period_days)];

        $size = $monitoringReport->size;

        if ($status === MonitoringReportStatus::Ready && \is_int($size)) {
            $details[] = Number::fileSize($size, maxPrecision: 1);
        }

        $details[] = $monitoringReport->requested_by_user_id !== null && $monitoringReport->requested_by_user_id === Filament::auth()->id()
            ? TranslatedText::of('admin/reports.list.requested_by_you', ['since' => $requestedAt])
            : TranslatedText::of('admin/reports.list.requested_by', [
                'name' => $monitoringReport->requestedBy->name ?? TranslatedText::of('admin/common.deleted_user'),
                'since' => $requestedAt,
            ]);

        if ($status !== MonitoringReportStatus::Pending && $monitoringReport->created_at !== null) {
            $details[] = TranslatedText::of('admin/reports.list.deleted_on', [
                'when' => $monitoringReport->created_at->addDays(MonitoringReport::RETENTION_DAYS)->diffForHumans(),
            ]);
        }

        return [
            'icon' => self::TYPE_ICONS[$monitoringReport->type->value],
            'name' => $monitoringReport->name(),
            'status' => [
                'label' => $status->label(),
                'color' => self::statusColor($status),
                'icon' => match ($status) {
                    MonitoringReportStatus::Pending => Heroicon::ArrowPath,
                    MonitoringReportStatus::Ready => Heroicon::CheckCircle,
                    MonitoringReportStatus::Failed => Heroicon::XCircle,
                },
                'spins' => $status === MonitoringReportStatus::Pending,
            ],
            'details' => $details,
            'notice' => match ($status) {
                MonitoringReportStatus::Pending => TranslatedText::of('admin/reports.list.pending_notice'),
                MonitoringReportStatus::Failed => TranslatedText::of('admin/reports.list.failed_notice'),
                MonitoringReportStatus::Ready => null,
            },
            'isFailed' => $status === MonitoringReportStatus::Failed,
        ];
    }

    /**
     * How many reports there are, or nothing while there is none, so the empty state stands alone.
     */
    private static function heading(): ?string
    {
        $reportCount = MonitoringReport::query()->count();

        return $reportCount === 0 ? null : trans_choice('admin/reports.list.count', $reportCount);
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
