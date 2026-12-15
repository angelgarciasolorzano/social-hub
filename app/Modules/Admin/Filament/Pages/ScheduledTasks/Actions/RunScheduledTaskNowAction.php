<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Actions;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\Admin\Services\ScheduledTaskRunner;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

/**
 * Runs a safe scheduled task right away, after a confirmation: a row action of the scheduled tasks table and, given
 * the task with `->record()`, a header action of its detail page. Only an administrator who may run the checks sees
 * it, and only on the tasks that change no data; `ScheduledTaskRunner` checks both again.
 */
class RunScheduledTaskNowAction
{
    public static function make(): Action
    {
        return Action::make('runNow')
            ->label(TranslatedText::of('admin/monitoring.scheduled_tasks.run_now.action'))
            ->icon(Heroicon::OutlinedPlay)
            ->color('primary')
            ->visible(static fn (MonitoredScheduledTask $record): bool => self::canRunChecks()
                && resolve(ScheduledTaskMonitor::class)->isSafeToRun($record))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedPlay)
            ->modalHeading(static fn (MonitoredScheduledTask $record): string => TranslatedText::of(
                'admin/monitoring.scheduled_tasks.run_now.confirmation_heading',
                ['task' => ScheduledTasksTable::taskLabel($record)],
            ))
            ->modalDescription(TranslatedText::of('admin/monitoring.scheduled_tasks.run_now.confirmation_description'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/monitoring.scheduled_tasks.run_now.confirm'))
            ->action(static function (MonitoredScheduledTask $record): void {
                $authenticatedUser = Filament::auth()->user();
                $taskLabel = ScheduledTasksTable::taskLabel($record);

                try {
                    throw_unless($authenticatedUser instanceof User, AuthorizationException::class);
                    $exitCode = resolve(ScheduledTaskRunner::class)->run($authenticatedUser, $record);
                } catch (AuthorizationException) {
                    Notification::make()
                        ->title(TranslatedText::of('admin/monitoring.scheduled_tasks.run_now.not_allowed'))
                        ->danger()
                        ->send();

                    return;
                }

                $exitCode === 0
                    ? Notification::make()
                        ->title(TranslatedText::of('admin/monitoring.scheduled_tasks.run_now.succeeded', ['task' => $taskLabel]))
                        ->success()
                        ->send()
                    : Notification::make()
                        ->title(TranslatedText::of('admin/monitoring.scheduled_tasks.run_now.failed', ['task' => $taskLabel]))
                        ->body(TranslatedText::of('admin/monitoring.scheduled_tasks.run_now.failed_body'))
                        ->danger()
                        ->send();
            });
    }

    private static function canRunChecks(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringRunChecks->value);
    }
}
