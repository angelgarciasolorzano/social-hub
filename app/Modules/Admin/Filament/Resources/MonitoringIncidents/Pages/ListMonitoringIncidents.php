<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringIncidents\Pages;

use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Support\Translation\TranslatedText;
use Filament\Resources\Pages\ListRecords;
use Override;

class ListMonitoringIncidents extends ListRecords
{
    #[Override]
    protected static string $resource = MonitoringIncidentResource::class;

    #[Override]
    public function getTitle(): string
    {
        return TranslatedText::of('admin/monitoring.incidents.title');
    }

    #[Override]
    public function getSubheading(): string
    {
        return TranslatedText::of('admin/monitoring.incidents.description');
    }

    #[Override]
    protected function getHeaderActions(): array
    {
        return [];
    }
}
