<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringIncidents\Pages;

use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Filament\Concerns\HasPageDescription;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Actions\RequestReportAction;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Support\Translation\TranslatedText;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Override;

/**
 * The incidents as an inbox of three tabs, one per status: the ones waiting for someone, the ones under review and the
 * resolved ones, each with how many it holds.
 */
class ListMonitoringIncidents extends ListRecords
{
    use HasPageDescription;

    public const string WAITING_TAB = 'waiting';

    public const string REVIEWING_TAB = 'reviewing';

    public const string RESOLVED_TAB = 'resolved';

    /**
     * The status of the incidents each tab shows.
     *
     * @var array<string, MonitoringIncidentStatus>
     */
    public const array TAB_STATUSES = [
        self::WAITING_TAB => MonitoringIncidentStatus::Open,
        self::REVIEWING_TAB => MonitoringIncidentStatus::Acknowledged,
        self::RESOLVED_TAB => MonitoringIncidentStatus::Resolved,
    ];

    /**
     * How many incidents each status holds, read once per request.
     *
     * @var array<string, int>|null
     */
    private ?array $statusCounts = null;

    #[Override]
    protected static string $resource = MonitoringIncidentResource::class;

    #[Override]
    public function getTitle(): string
    {
        return TranslatedText::of('admin/incidents.title');
    }

    #[Override]
    public function getSubheading(): HtmlString
    {
        return self::pageDescription(TranslatedText::of('admin/incidents.description'));
    }

    /**
     * @return array<string, Tab>
     */
    #[Override]
    public function getTabs(): array
    {
        $waitingCount = $this->countOf(self::WAITING_TAB);

        return [
            self::WAITING_TAB => $this->tab(self::WAITING_TAB, Heroicon::OutlinedBellAlert)
                ->badgeColor($waitingCount > 0 ? 'danger' : 'gray'),
            self::REVIEWING_TAB => $this->tab(self::REVIEWING_TAB, Heroicon::OutlinedEye),
            self::RESOLVED_TAB => $this->tab(self::RESOLVED_TAB, Heroicon::OutlinedCheckCircle),
        ];
    }

    /**
     * The inbox opens on the incidents nobody took when there is any, and on the ones under review otherwise.
     */
    #[Override]
    public function getDefaultActiveTab(): string
    {
        return $this->countOf(self::WAITING_TAB) > 0 ? self::WAITING_TAB : self::REVIEWING_TAB;
    }

    /**
     * How many incidents the tab holds.
     */
    public function countOf(string $tab): int
    {
        $this->statusCounts ??= $this->readStatusCounts();

        return $this->statusCounts[self::TAB_STATUSES[$tab]->value] ?? 0;
    }

    /**
     * @return Action[]
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            RequestReportAction::make(MonitoringReportType::Incidents),
        ];
    }

    /**
     * How many incidents each status holds, in one query.
     *
     * @return array<string, int>
     */
    private function readStatusCounts(): array
    {
        $statusCounts = [];
        $rows = MonitoringIncident::query()->toBase()->selectRaw('status, count(*) as aggregate')->groupBy('status')->get();

        foreach ($rows as $row) {
            if (\is_string($row->status ?? null) && is_numeric($row->aggregate ?? null)) {
                $statusCounts[$row->status] = (int) $row->aggregate;
            }
        }

        return $statusCounts;
    }

    private function tab(string $tab, Heroicon $heroicon): Tab
    {
        $monitoringIncidentStatus = self::TAB_STATUSES[$tab];

        return Tab::make(TranslatedText::of("admin/incidents.inbox.tabs.{$tab}"))
            ->icon($heroicon)
            ->badge($this->countOf($tab))
            ->badgeTooltip(trans_choice('admin/incidents.inbox.count', $this->countOf($tab), ['count' => $this->countOf($tab)]))
            ->modifyQueryUsing(static function (Builder $query) use ($monitoringIncidentStatus): Builder {
                $query->getQuery()->where('status', $monitoringIncidentStatus->value);

                return $query;
            });
    }
}
