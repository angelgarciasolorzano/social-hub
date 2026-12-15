<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Queue\Widgets;

use App\Modules\Admin\Data\QueueMetricsData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Services\QueueMetrics;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Override;

/**
 * One row per queue Horizon works, from `QueueMetrics`: its pending jobs, how long a new job waits, its processes
 * and its wait limit. The wait turns amber when it is over the limit. When Horizon's Redis does not answer, the
 * table is empty and says so.
 */
class QueueWorkloadTable extends TableWidget
{
    use HasDashboardHeadingIcon;

    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    private ?QueueMetricsData $queueMetricsData = null;

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    #[Override]
    public function table(Table $table): Table
    {
        return $table
            ->heading(self::dashboardHeading(
                TranslatedText::of('admin/monitoring.queue.workload.heading'),
                Heroicon::OutlinedQueueList,
            ))
            ->description(TranslatedText::of('admin/monitoring.queue.workload.description'))
            ->records(fn (): array => $this->workloadRecords())
            ->columns([
                TextColumn::make('name')
                    ->label(TranslatedText::of('admin/monitoring.queue.workload.columns.name'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('pending')
                    ->label(TranslatedText::of('admin/monitoring.queue.workload.columns.pending'))
                    ->numeric(),
                TextColumn::make('waitSeconds')
                    ->label(TranslatedText::of('admin/monitoring.queue.workload.columns.wait'))
                    ->formatStateUsing(static fn (int $state): string => QueueOverview::duration($state))
                    ->color(static fn (array $record): ?string => $record['exceedsWaitLimit'] === true ? 'warning' : null)
                    ->icon(static fn (array $record): ?Heroicon => $record['exceedsWaitLimit'] === true ? Heroicon::OutlinedExclamationTriangle : null),
                TextColumn::make('processes')
                    ->label(TranslatedText::of('admin/monitoring.queue.workload.columns.processes'))
                    ->numeric(),
                TextColumn::make('waitLimitSeconds')
                    ->label(TranslatedText::of('admin/monitoring.queue.workload.columns.wait_limit'))
                    ->formatStateUsing(static fn (int $state): string => QueueOverview::duration($state))
                    ->placeholder(TranslatedText::of('admin/monitoring.queue.workload.no_limit')),
            ])
            ->paginated(false)
            ->emptyStateIcon(fn (): Heroicon => $this->queueMetrics()->available ? Heroicon::OutlinedQueueList : Heroicon::OutlinedSignalSlash)
            ->emptyStateHeading(fn (): string => TranslatedText::of($this->queueMetrics()->available
                ? 'admin/monitoring.queue.workload.empty_heading'
                : 'admin/monitoring.queue.unavailable.heading'))
            ->emptyStateDescription(fn (): string => TranslatedText::of($this->queueMetrics()->available
                ? 'admin/monitoring.queue.workload.empty_description'
                : 'admin/monitoring.queue.unavailable.description'));
    }

    /**
     * Horizon's queues keyed by their position, not by their name: Horizon's workload names a queue without its
     * connection, so two connections with a queue of the same name are two rows.
     *
     * @return array<string, array{name: string, pending: int, waitSeconds: int, processes: int, waitLimitSeconds: int|null, exceedsWaitLimit: bool}>
     */
    private function workloadRecords(): array
    {
        $records = [];

        foreach ($this->queueMetrics()->queues as $position => $queue) {
            $records['queue-'.$position] = $queue;
        }

        return $records;
    }

    /**
     * The queue's metrics, read once per request.
     */
    private function queueMetrics(): QueueMetricsData
    {
        return $this->queueMetricsData ??= resolve(QueueMetrics::class)->current();
    }
}
