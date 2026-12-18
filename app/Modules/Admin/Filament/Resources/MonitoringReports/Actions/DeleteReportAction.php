<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringReports\Actions;

use App\Modules\Admin\Filament\Resources\MonitoringReports\Concerns\HandlesReportActions;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Services\MonitoringReportManager;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

/**
 * Deletes a report and its file, after a confirmation. One that somebody else already deleted counts as deleted;
 * when the disk cannot delete the file, the report stays and the error is reported.
 */
class DeleteReportAction
{
    use HandlesReportActions;

    public static function make(): Action
    {
        return Action::make('deleteReport')
            ->label(TranslatedText::of('admin/monitoring.reports.delete.action'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->authorize('delete')
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalHeading(TranslatedText::of('admin/monitoring.reports.delete.confirmation_heading'))
            ->modalDescription(TranslatedText::of('admin/monitoring.reports.delete.confirmation_description'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/monitoring.reports.delete.confirm'))
            ->action(static function (MonitoringReport $record): void {
                try {
                    $isDeleted = self::handleReport(static fn (User $user): bool => resolve(MonitoringReportManager::class)->delete($user, $record));
                } catch (RuntimeException $runtimeException) {
                    report($runtimeException);
                    self::notifyFailure(TranslatedText::of('admin/monitoring.reports.delete.failed'));

                    return;
                }

                if ($isDeleted !== null) {
                    Notification::make()->title(TranslatedText::of('admin/monitoring.reports.delete.done'))->success()->send();
                }
            });
    }
}
