<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringIncidents\Actions;

use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Concerns\HandlesIncidentActions;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Services\MonitoringIncidentManager;
use App\Modules\Admin\Services\MonitoringIncidentNotifier;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/**
 * Marks an open incident as under review by the signed-in administrator and announces it, so nobody else starts on
 * the same problem. It works in a row of the table and in the header of the detail page. A notice that fails does
 * not undo it.
 */
class AcknowledgeIncidentAction
{
    use HandlesIncidentActions;

    public static function make(): Action
    {
        return Action::make('acknowledgeIncident')
            ->label(TranslatedText::of('admin/monitoring.incidents.acknowledge.action'))
            ->icon(Heroicon::OutlinedHandRaised)
            ->color('primary')
            ->authorize('acknowledge')
            ->visible(static fn (MonitoringIncident $record): bool => $record->status === MonitoringIncidentStatus::Open)
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedHandRaised)
            ->modalHeading(static fn (MonitoringIncident $record): string => TranslatedText::of(
                'admin/monitoring.incidents.acknowledge.confirmation_heading',
                ['target' => $record->targetLabel()],
            ))
            ->modalDescription(TranslatedText::of('admin/monitoring.incidents.acknowledge.confirmation_description'))
            ->modalSubmitActionLabel(TranslatedText::of('admin/monitoring.incidents.acknowledge.confirm'))
            ->action(static function (MonitoringIncident $record): void {
                $hasChanged = self::handleIncident(
                    static fn (User $user): bool => resolve(MonitoringIncidentManager::class)->acknowledge($user, $record),
                    'acknowledge',
                );

                $record->refresh();

                if ($hasChanged) {
                    resolve(MonitoringIncidentNotifier::class)->notifyAcknowledged($record);
                }
            });
    }
}
