<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringIncidents\Pages;

use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Actions\AcknowledgeIncidentAction;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Actions\AddIncidentNoteAction;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Actions\ResolveIncidentAction;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Override;

/**
 * One incident (`/admin/monitoring-incidents/{record}`): its summary, its last message and its timeline, with the
 * actions to add a note, take it and resolve it. The incident's notices link here.
 *
 * @method MonitoringIncident getRecord()
 */
class ViewMonitoringIncident extends ViewRecord
{
    #[Override]
    protected static string $resource = MonitoringIncidentResource::class;

    #[Override]
    public function getTitle(): string
    {
        return TranslatedText::of('admin/incidents.detail.title', ['target' => $this->getRecord()->targetLabel()]);
    }

    #[Override]
    public function getBreadcrumb(): string
    {
        return TranslatedText::of('admin/incidents.detail.breadcrumb');
    }

    /**
     * @return array<Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            AddIncidentNoteAction::make(),
            AcknowledgeIncidentAction::make(),
            ResolveIncidentAction::make(),
        ];
    }
}
