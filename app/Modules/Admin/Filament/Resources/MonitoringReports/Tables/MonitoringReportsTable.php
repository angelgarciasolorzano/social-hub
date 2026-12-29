<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringReports\Tables;

use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Pages\ViewScheduledTask;
use App\Modules\Admin\Filament\Pages\SystemInfo\SystemInfo;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Actions\DeleteReportAction;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Actions\DownloadReportAction;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\User\Enums\UserImageType;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

/**
 * The monitoring reports of every administrator, newest first, in Filament's own columns: the report with the icon of
 * its type and a line under it (its size and when it is deleted, or what being generated or having failed means),
 * linked to the page it is about; its status; its period; who asked for it, with their profile picture and a link to
 * their profile; and when. The heading counts them after a document icon, and the description says how they are
 * ordered; while one is still being generated, it also says the table refreshes itself, so that it shows when it is
 * ready.
 */
class MonitoringReportsTable
{
    use HasDashboardHeadingIcon;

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

    /**
     * The icon of each status, on its badge.
     *
     * @var array<string, Heroicon>
     */
    private const array STATUS_ICONS = [
        'pending' => Heroicon::ArrowPath,
        'ready' => Heroicon::CheckCircle,
        'failed' => Heroicon::XCircle,
    ];

    public static function configure(Table $table): Table
    {
        $dateFormat = TranslatedText::of('admin/reports.date_format');

        /** @var array<string, int>|null $scheduledTaskIds */
        $scheduledTaskIds = null;

        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with(['requestedBy:id,name', 'requestedBy.media']))
            ->defaultSort(static fn (Builder $query): Builder => $query->latest()->orderByDesc('id'))
            ->poll(static fn (): ?string => self::hasPendingReports() ? self::POLLING_INTERVAL : null)
            ->heading(static fn (): ?HtmlString => self::heading())
            ->description(static fn (): ?string => self::description())
            ->columns([
                TextColumn::make('name')
                    ->label(TranslatedText::of('admin/reports.columns.report'))
                    ->state(static fn (MonitoringReport $monitoringReport): string => $monitoringReport->name())
                    ->icon(static fn (MonitoringReport $monitoringReport): Heroicon => self::TYPE_ICONS[$monitoringReport->type->value])
                    ->iconColor('gray')
                    ->weight(FontWeight::Medium)
                    ->description(static fn (MonitoringReport $monitoringReport): string|HtmlString => self::note($monitoringReport))
                    ->url(static function (MonitoringReport $monitoringReport) use (&$scheduledTaskIds): ?string {
                        if ($scheduledTaskIds === null) {
                            /** @var array<string, int> $taskIds */
                            $taskIds = MonitoredScheduledTask::query()->pluck('id', 'name')->all();
                            $scheduledTaskIds = $taskIds;
                        }

                        return self::subjectUrl($monitoringReport, $scheduledTaskIds);
                    })
                    ->wrap()
                    ->extraCellAttributes(['class' => 'min-w-64']),
                TextColumn::make('status')
                    ->label(TranslatedText::of('admin/reports.columns.status'))
                    ->badge()
                    ->formatStateUsing(static fn (MonitoringReportStatus $state): string => $state->label())
                    ->color(static fn (MonitoringReportStatus $state): string => self::statusColor($state))
                    ->icon(static fn (MonitoringReportStatus $state): Heroicon => self::STATUS_ICONS[$state->value]),
                TextColumn::make('period_days')
                    ->label(TranslatedText::of('admin/reports.columns.period'))
                    ->formatStateUsing(static fn (int $state): string => trans_choice('admin/reports.period_days', $state)),
                ImageColumn::make('requester_picture')
                    ->label(TranslatedText::of('admin/reports.columns.requester_picture'))
                    ->state(static fn (MonitoringReport $monitoringReport): ?string => $monitoringReport->requestedBy instanceof User
                        ? url($monitoringReport->requestedBy->getFirstMediaUrl(UserImageType::PROFILE_PICTURE->value()))
                        : null)
                    ->defaultImageUrl(asset(User::DEFAULT_PROFILE_PICTURE_PATH))
                    ->imageSize(32)
                    ->circular()
                    ->alt(static fn (MonitoringReport $monitoringReport): string => TranslatedText::of('admin/reports.columns.requester_picture_alt', [
                        'name' => $monitoringReport->requestedBy->name ?? TranslatedText::of('admin/common.deleted_user'),
                    ])),
                TextColumn::make('requestedBy.name')
                    ->label(TranslatedText::of('admin/reports.columns.requested_by'))
                    ->placeholder(TranslatedText::of('admin/common.deleted_user'))
                    ->url(static fn (MonitoringReport $monitoringReport): ?string => $monitoringReport->requestedBy instanceof User && UserResource::canView($monitoringReport->requestedBy)
                        ? UserResource::getUrl('view', ['record' => $monitoringReport->requestedBy])
                        : null)
                    ->color(static fn (MonitoringReport $monitoringReport): ?string => $monitoringReport->requestedBy instanceof User && UserResource::canView($monitoringReport->requestedBy) ? 'primary' : null)
                    ->wrap()
                    ->extraAttributes(['class' => 'wrap-anywhere'])
                    ->extraCellAttributes(['class' => 'min-w-24']),
                TextColumn::make('created_at')
                    ->label(TranslatedText::of('admin/reports.columns.requested_at'))
                    ->since()
                    ->dateTimeTooltip($dateFormat)
                    ->sortable(),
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
     * The line under the name of a report: while it is generated, that a notice comes when it is ready; after it
     * failed, what to do, in the danger color; once ready, its size and when it is deleted.
     */
    public static function note(MonitoringReport $monitoringReport): string|HtmlString
    {
        return match ($monitoringReport->status) {
            MonitoringReportStatus::Pending => TranslatedText::of('admin/reports.list.pending_notice'),
            MonitoringReportStatus::Failed => new HtmlString('<span data-report-failed-notice class="text-danger-600 dark:text-danger-400">'.e(TranslatedText::of('admin/reports.list.failed_notice')).'</span>'),
            MonitoringReportStatus::Ready => self::readyNote($monitoringReport),
        };
    }

    /**
     * The page a report is about: the system page, the incidents, or the detail of its check or task while that
     * still exists. The ids of the monitored tasks come in once for the whole page, by name.
     *
     * @param  array<string, int>  $scheduledTaskIds
     */
    public static function subjectUrl(MonitoringReport $monitoringReport, array $scheduledTaskIds): ?string
    {
        $targetKey = $monitoringReport->target_key;

        return match ($monitoringReport->type) {
            MonitoringReportType::System => SystemInfo::getUrl(),
            MonitoringReportType::Incidents => MonitoringIncidentResource::getUrl(),
            MonitoringReportType::HealthCheck => $targetKey !== null && ViewHealthCheck::isRegisteredCheck($targetKey)
                ? ViewHealthCheck::getUrl(['check' => $targetKey])
                : null,
            MonitoringReportType::ScheduledTask => $targetKey !== null && isset($scheduledTaskIds[$targetKey])
                ? ViewScheduledTask::getUrl(['task' => $scheduledTaskIds[$targetKey]])
                : null,
        };
    }

    /**
     * The size of a ready report, when it is known, and when it is deleted.
     */
    private static function readyNote(MonitoringReport $monitoringReport): string
    {
        $parts = [];

        if (\is_int($monitoringReport->size)) {
            $parts[] = Number::fileSize($monitoringReport->size, maxPrecision: 1);
        }

        if ($monitoringReport->created_at !== null) {
            $parts[] = TranslatedText::of('admin/reports.list.deleted_on', [
                'when' => $monitoringReport->created_at->addDays(MonitoringReport::RETENTION_DAYS)->diffForHumans(),
            ]);
        }

        return implode(' · ', $parts);
    }

    /**
     * How many reports there are, after a document icon, or nothing while there is none, so the empty state stands
     * alone.
     */
    private static function heading(): ?HtmlString
    {
        $reportCount = MonitoringReport::query()->count();

        return $reportCount === 0
            ? null
            : self::dashboardHeading(trans_choice('admin/reports.list.count', $reportCount), Heroicon::OutlinedDocumentText);
    }

    /**
     * How the reports are ordered and what each one shows, and that the table refreshes itself while one is being
     * generated; nothing while there is none, as the heading.
     */
    private static function description(): ?string
    {
        if (! MonitoringReport::query()->exists()) {
            return null;
        }

        $description = TranslatedText::of('admin/reports.list.description');

        return self::hasPendingReports() ? $description.' '.TranslatedText::of('admin/reports.list.refreshing') : $description;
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
