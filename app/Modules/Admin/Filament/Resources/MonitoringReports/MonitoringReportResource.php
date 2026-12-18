<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringReports;

use App\Modules\Admin\Filament\Resources\MonitoringReports\Pages\ListMonitoringReports;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Tables\MonitoringReportsTable;
use App\Modules\Admin\Models\MonitoringReport;
use App\Support\Translation\TranslatedText;
use BackedEnum;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Override;

/**
 * The PDF reports of the monitoring (`/admin/monitoring-reports`). Access is decided by MonitoringReportPolicy.
 */
class MonitoringReportResource extends Resource
{
    #[Override]
    protected static ?string $model = MonitoringReport::class;

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    #[Override]
    public static function getModelLabel(): string
    {
        return TranslatedText::of('admin/monitoring.reports.model_label');
    }

    #[Override]
    public static function getPluralModelLabel(): string
    {
        return TranslatedText::of('admin/monitoring.reports.plural_model_label');
    }

    #[Override]
    public static function getNavigationGroup(): string
    {
        return TranslatedText::of('admin/monitoring.navigation_group');
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return TranslatedText::of('admin/monitoring.reports.navigation_label');
    }

    public static function table(Table $table): Table
    {
        return MonitoringReportsTable::configure($table);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListMonitoringReports::route('/'),
        ];
    }
}
