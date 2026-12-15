<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringIncidents;

use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Pages\ListMonitoringIncidents;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Pages\ViewMonitoringIncident;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Schemas\MonitoringIncidentInfolist;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Tables\MonitoringIncidentsTable;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Support\Translation\TranslatedText;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Override;

/**
 * The incidents of the health checks and scheduled tasks (`/admin/monitoring-incidents`). Access is decided by
 * MonitoringIncidentPolicy.
 */
class MonitoringIncidentResource extends Resource
{
    #[Override]
    protected static ?string $model = MonitoringIncident::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    #[Override]
    public static function getModelLabel(): string
    {
        return TranslatedText::of('admin/monitoring.incidents.model_label');
    }

    #[Override]
    public static function getPluralModelLabel(): string
    {
        return TranslatedText::of('admin/monitoring.incidents.plural_model_label');
    }

    #[Override]
    public static function getNavigationGroup(): string
    {
        return TranslatedText::of('admin/monitoring.navigation_group');
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return TranslatedText::of('admin/monitoring.incidents.navigation_label');
    }

    public static function infolist(Schema $schema): Schema
    {
        return MonitoringIncidentInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MonitoringIncidentsTable::configure($table);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListMonitoringIncidents::route('/'),
            'view' => ViewMonitoringIncident::route('/{record}'),
        ];
    }
}
