<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringIncidents\Actions;

use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Concerns\HandlesIncidentActions;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Services\MonitoringIncidentManager;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/**
 * Resolves an active incident by hand, warning that the same problem is not announced again until its target
 * recovers or it gets worse. It works in a row of the table and in the header of the detail page. The resolution is
 * announced by the next `monitoring:sync-incidents`.
 */
class ResolveIncidentAction
{
    use HandlesIncidentActions;

    public static function make(): Action
    {
        return Action::make('resolveIncident')
            ->label(TranslatedText::of('admin/monitoring.incidents.resolve.action'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->authorize('resolve')
            ->visible(static fn (MonitoringIncident $record): bool => $record->status !== MonitoringIncidentStatus::Resolved)
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedCheckCircle)
            ->modalHeading(static fn (MonitoringIncident $record): string => TranslatedText::of(
                'admin/monitoring.incidents.resolve.confirmation_heading',
                ['target' => $record->targetLabel()],
            ))
            ->modalDescription(TranslatedText::of('admin/monitoring.incidents.resolve.confirmation_description'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/monitoring.incidents.resolve.confirm'))
            ->action(static function (MonitoringIncident $record): void {
                self::handleIncident(
                    static fn (User $user): bool => resolve(MonitoringIncidentManager::class)->resolve($user, $record),
                    'resolve',
                );

                $record->refresh();
            });
    }
}
