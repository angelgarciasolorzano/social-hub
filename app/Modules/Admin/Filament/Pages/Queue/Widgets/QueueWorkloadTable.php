<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Queue\Widgets;

use App\Modules\Admin\Data\QueueJobFlowData;
use App\Modules\Admin\Data\QueueMetricsData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Services\QueueMetrics;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Contracts\View\View;
use Override;

/**
 * The queues Horizon works, from `QueueMetrics`: for each one its pending jobs, the jobs running, how long a new job
 * waits against its limit (a bar that is green within the limit, amber past `NEAR_WAIT_LIMIT_PERCENT` of it and red,
 * with an icon and a text, once the wait is over the limit) and its processes. With a single queue a table of one row says little, so the widget shows that queue as a card instead.
 * When Horizon's Redis does not answer, or there is no queue, the table is empty and says so.
 *
 * @phpstan-type QueueRow array{name: string, pending: int, processing: int|null, waitSeconds: int, processes: int, waitLimitSeconds: int|null, exceedsWaitLimit: bool}
 */
class QueueWorkloadTable extends TableWidget
{
    use HasDashboardHeadingIcon;

    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    /**
     * The share of the limit past which a wait is near its limit and its bar turns amber.
     */
    public const int NEAR_WAIT_LIMIT_PERCENT = 75;

    /**
     * The narrowest bar drawn for a queue with a limit, so a wait of a few seconds still shows the queue's tone.
     */
    public const int MIN_WAIT_BAR_PERCENT = 3;

    private const string WAIT_VIEW = 'admin::filament.queue.queue-wait';

    private const string SINGLE_QUEUE_VIEW = 'admin::filament.queue.queue-single';

    private ?QueueMetricsData $queueMetricsData = null;

    private ?QueueJobFlowData $queueJobFlowData = null;

    private bool $hasReadJobFlow = false;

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
                TranslatedText::of('admin/queue.workload.heading'),
                Heroicon::OutlinedQueueList,
            ))
            ->description(TranslatedText::of('admin/queue.workload.queue_description'))
            ->records(fn (): array => $this->workloadRecords())
            ->content(fn (): ?View => $this->singleQueueCard())
            ->columns([
                TextColumn::make('name')
                    ->label(TranslatedText::of('admin/queue.workload.columns.name'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('pending')
                    ->label(TranslatedText::of('admin/queue.workload.columns.pending'))
                    ->numeric(),
                TextColumn::make('processing')
                    ->label(TranslatedText::of('admin/queue.workload.processing'))
                    ->numeric()
                    ->placeholder('—'),
                ViewColumn::make('waitSeconds')
                    ->label(TranslatedText::of('admin/queue.workload.wait_and_limit'))
                    ->view(self::WAIT_VIEW),
                TextColumn::make('processes')
                    ->label(TranslatedText::of('admin/queue.workload.columns.processes'))
                    ->numeric(),
            ])
            ->paginated(false)
            ->emptyStateIcon(fn (): Heroicon => $this->queueMetrics()->available ? Heroicon::OutlinedQueueList : Heroicon::OutlinedSignalSlash)
            ->emptyStateHeading(fn (): string => TranslatedText::of($this->queueMetrics()->available
                ? 'admin/queue.workload.empty_heading'
                : 'admin/queue.unavailable.heading'))
            ->emptyStateDescription(fn (): string => TranslatedText::of($this->queueMetrics()->available
                ? 'admin/queue.workload.empty_description'
                : 'admin/queue.unavailable.description'));
    }

    /**
     * The wait of a queue against its limit, as the bar and the cards print it: the share of the limit already spent
     * (capped at 100), the text and the tone of the bar (`within`, `near` past `NEAR_WAIT_LIMIT_PERCENT`, `over` once
     * the wait passes the limit), or the wait alone and the `none` tone when the queue has no limit.
     *
     * @param  QueueRow  $queue
     * @return array{percent: int|null, text: string, tone: 'within'|'near'|'over'|'none'}
     */
    public static function waitAgainstLimit(array $queue, bool $inSentence = false): array
    {
        $wait = QueueOverview::duration($queue['waitSeconds']);

        if ($queue['waitLimitSeconds'] === null || $queue['waitLimitSeconds'] <= 0) {
            return ['percent' => null, 'text' => TranslatedText::of('admin/queue.workload.wait_without_limit', ['wait' => $wait]), 'tone' => 'none'];
        }

        $percent = min(100, (int) round($queue['waitSeconds'] / $queue['waitLimitSeconds'] * 100));

        return [
            'percent' => $percent,
            'tone' => match (true) {
                $queue['exceedsWaitLimit'] => 'over',
                $percent > self::NEAR_WAIT_LIMIT_PERCENT => 'near',
                default => 'within',
            },
            'text' => TranslatedText::of(
                $inSentence ? 'admin/queue.workload.single_wait' : 'admin/queue.workload.wait_of_limit',
                ['wait' => $wait, 'limit' => QueueOverview::duration($queue['waitLimitSeconds'])],
            ),
        ];
    }

    /**
     * The only queue as a card, or nothing when there are none or several, so the table shows its rows or its empty
     * state.
     */
    private function singleQueueCard(): ?View
    {
        $records = $this->workloadRecords();

        if (\count($records) !== 1) {
            return null;
        }

        return view(self::SINGLE_QUEUE_VIEW, ['queue' => array_first($records)]);
    }

    /**
     * Horizon's queues keyed by their position, not by their name: Horizon's workload names a queue without its
     * connection, so two connections with a queue of the same name are two rows. The jobs running come from the job
     * flow, which counts them by queue name; without it they are unknown.
     *
     * @return array<string, QueueRow>
     */
    private function workloadRecords(): array
    {
        $processingByQueue = $this->jobFlow()?->processingByQueue;
        $records = [];

        foreach ($this->queueMetrics()->queues as $position => $queue) {
            $records['queue-'.$position] = [
                ...$queue,
                'processing' => $processingByQueue === null ? null : ($processingByQueue[$queue['name']] ?? 0),
            ];
        }

        return $records;
    }

    /**
     * The job flow, read once per request and only when Redis answered.
     */
    private function jobFlow(): ?QueueJobFlowData
    {
        if (! $this->hasReadJobFlow) {
            $this->queueJobFlowData = resolve(QueueMetrics::class)->jobFlow($this->queueMetrics());
            $this->hasReadJobFlow = true;
        }

        return $this->queueJobFlowData;
    }

    /**
     * The queue's metrics, read once per request.
     */
    private function queueMetrics(): QueueMetricsData
    {
        return $this->queueMetricsData ??= resolve(QueueMetrics::class)->current();
    }
}
