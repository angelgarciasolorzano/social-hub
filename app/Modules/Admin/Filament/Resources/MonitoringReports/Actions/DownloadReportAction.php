<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringReports\Actions;

use App\Modules\Admin\Enums\MonitoringReportStatus;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Concerns\HandlesReportActions;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Services\MonitoringReportManager;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads the file of a report. It is only shown when the report is ready.
 */
class DownloadReportAction
{
    use HandlesReportActions;

    public static function make(): Action
    {
        return Action::make('downloadReport')
            ->label(TranslatedText::of('admin/monitoring.reports.download.action'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->authorize('download')
            ->visible(static fn (MonitoringReport $record): bool => $record->status === MonitoringReportStatus::Ready)
            ->action(static fn (MonitoringReport $record): ?StreamedResponse => self::handleReport(
                static fn (User $user): StreamedResponse => resolve(MonitoringReportManager::class)->download($user, $record),
            ));
    }
}
