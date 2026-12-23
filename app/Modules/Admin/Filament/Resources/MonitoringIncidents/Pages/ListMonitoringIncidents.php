<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\MonitoringIncidents\Pages;

use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Filament\Concerns\HasPageDescription;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Filament\Resources\MonitoringReports\Actions\RequestReportAction;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Services\MonitoringIncidentStats;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonInterval;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Override;

/**
 * The incidents as an inbox of three tabs, one per status: the ones waiting for someone, the ones under review and the
 * resolved ones, each with how many it holds. Above the tabs, a summary of what is waiting and how long the team took
 * to take and to resolve the incidents of the last days, from `MonitoringIncidentStats`.
 *
 * @phpstan-import-type ResponseTime from MonitoringIncidentStats
 *
 * @phpstan-type SummaryCard array{key: string, icon: Heroicon, label: string, value: string, isMissing: bool, detail: string, tone: 'danger'|'success'|'gray'}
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

    /**
     * The cards of the summary, read once per request.
     *
     * @var list<SummaryCard>|null
     */
    private ?array $summaryCards = null;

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
     * Filament's list page with the summary above the tabs.
     */
    #[Override]
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                View::make('admin::filament.incidents.incident-summary')
                    ->viewData(fn (): array => ['cards' => $this->summaryCards()]),
                $this->getTabsContentComponent(),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
                EmbeddedTable::make(),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
            ]);
    }

    /**
     * The three cards of the summary: the unresolved incidents with how many are critical, and the two average
     * response times of the last days, or why there is none.
     *
     * @return list<SummaryCard>
     */
    public function summaryCards(): array
    {
        if ($this->summaryCards !== null) {
            return $this->summaryCards;
        }

        $summary = resolve(MonitoringIncidentStats::class)->summary();
        $hasNothingWaiting = $summary['unresolved'] === 0;

        return $this->summaryCards = [
            [
                'key' => 'unresolved',
                'icon' => Heroicon::OutlinedBellAlert,
                'label' => TranslatedText::of('admin/incidents.inbox.summary.unresolved'),
                'value' => (string) Number::format($summary['unresolved'], locale: app()->getLocale()),
                'isMissing' => false,
                'detail' => $hasNothingWaiting
                    ? TranslatedText::of('admin/incidents.inbox.summary.nothing_waiting')
                    : trans_choice('admin/incidents.inbox.summary.critical', $summary['critical'], ['count' => $summary['critical']]),
                'tone' => match (true) {
                    $hasNothingWaiting => 'success',
                    $summary['critical'] > 0 => 'danger',
                    default => 'gray',
                },
            ],
            $this->responseTimeCard('time_to_acknowledge', Heroicon::OutlinedEye, $summary['timeToAcknowledge'], 'nobody_acknowledged'),
            $this->responseTimeCard('time_to_resolve', Heroicon::OutlinedCheckCircle, $summary['timeToResolve'], 'none_resolved'),
        ];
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

    /**
     * @param  ResponseTime  $responseTime
     * @return SummaryCard
     */
    private function responseTimeCard(string $key, Heroicon $heroicon, array $responseTime, string $withoutDataKey): array
    {
        $days = MonitoringIncidentStats::AVERAGE_WINDOW_DAYS;
        $averageSeconds = $responseTime['averageSeconds'];

        return [
            'key' => $key,
            'icon' => $heroicon,
            'label' => TranslatedText::of("admin/incidents.inbox.summary.{$key}"),
            'value' => $averageSeconds === null
                ? TranslatedText::of('admin/incidents.inbox.summary.no_data')
                : CarbonInterval::seconds($averageSeconds)->cascade()->locale(app()->getLocale())->forHumans(['parts' => 2]),
            'isMissing' => $averageSeconds === null,
            'detail' => $averageSeconds === null
                ? TranslatedText::of("admin/incidents.inbox.summary.{$withoutDataKey}", ['days' => $days])
                : trans_choice('admin/incidents.inbox.summary.average_of', $responseTime['count'], ['count' => $responseTime['count'], 'days' => $days]),
            'tone' => 'gray',
        ];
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
