<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringReports\Pages;

use App\Modules\Admin\Filament\Concerns\HasPageDescription;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Actions\RequestReportAction;
use App\Modules\Admin\Filament\Resources\MonitoringReports\MonitoringReportResource;
use App\Modules\Admin\Models\MonitoringReport;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\HtmlString;
use Override;

class ListMonitoringReports extends ListRecords
{
    use HasPageDescription;

    #[Override]
    protected static string $resource = MonitoringReportResource::class;

    #[Override]
    public function getTitle(): string
    {
        return TranslatedText::of('admin/reports.title');
    }

    #[Override]
    public function getSubheading(): HtmlString
    {
        return self::pageDescription(trans_choice('admin/reports.description', MonitoringReport::RETENTION_DAYS));
    }

    /**
     * @return Action[]
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            RequestReportAction::forAnyReport(),
        ];
    }
}
