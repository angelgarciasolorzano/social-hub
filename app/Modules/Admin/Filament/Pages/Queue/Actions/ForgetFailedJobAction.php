<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Queue\Actions;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Pages\Queue\Tables\FailedJobsTable;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Services\FailedJobManager;
use App\Support\Translation\TranslatedText;
use App\User\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;

/**
 * Discards failed jobs: it deletes each failure without running the job again. `make()` is the action of one job (a
 * row of the failed jobs table, or the header of its detail page given the job with `->record()`) and `bulk()` the
 * action of the selected rows. Both ask for a confirmation, are only shown to an administrator who may run the
 * monitoring checks and say how many jobs they handled; `FailedJobManager` checks the permission again and audits
 * each job.
 */
class ForgetFailedJobAction
{
    public static function make(): Action
    {
        return Action::make('forgetFailedJob')
            ->label(TranslatedText::of('admin/monitoring.queue.forget.action'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(self::canRunChecks(...))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalHeading(static fn (FailedJob $record): string => TranslatedText::of(
                'admin/monitoring.queue.forget.confirmation_heading',
                ['job' => FailedJobsTable::jobLabel($record)],
            ))
            ->modalDescription(TranslatedText::of('admin/monitoring.queue.forget.confirmation_description'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/monitoring.queue.forget.confirm'))
            ->action(static fn (FailedJob $record): bool => self::handle([$record->uuid]));
    }

    public static function bulk(): BulkAction
    {
        return BulkAction::make('forgetFailedJobs')
            ->label(TranslatedText::of('admin/monitoring.queue.forget.bulk_action'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(self::canRunChecks(...))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalHeading(TranslatedText::of('admin/monitoring.queue.forget.bulk_confirmation_heading'))
            ->modalDescription(TranslatedText::of('admin/monitoring.queue.forget.confirmation_description'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/monitoring.queue.forget.confirm'))
            ->deselectRecordsAfterCompletion()
            ->action(static function (Collection $records): void {
                self::handle($records
                    ->filter(static fn (mixed $record): bool => $record instanceof FailedJob)
                    ->map(static fn (FailedJob $failedJob): string => $failedJob->uuid)
                    ->values()
                    ->all());
            });
    }

    /**
     * Hand the jobs to `FailedJobManager` and say how many it handled; false when the administrator may not.
     *
     * @param  list<string>  $uuids
     */
    private static function handle(array $uuids): bool
    {
        $authenticatedUser = Filament::auth()->user();

        try {
            throw_unless($authenticatedUser instanceof User, AuthorizationException::class);
            $handledCount = resolve(FailedJobManager::class)->forget($authenticatedUser, $uuids);
        } catch (AuthorizationException) {
            Notification::make()
                ->title(TranslatedText::of('admin/monitoring.queue.not_allowed'))
                ->danger()
                ->send();

            return false;
        }

        Notification::make()
            ->title(trans_choice('admin/monitoring.queue.forget.done', $handledCount))
            ->color($handledCount > 0 ? 'success' : 'warning')
            ->icon($handledCount > 0 ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedExclamationTriangle)
            ->send();

        return $handledCount > 0;
    }

    private static function canRunChecks(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringRunChecks->value);
    }
}
