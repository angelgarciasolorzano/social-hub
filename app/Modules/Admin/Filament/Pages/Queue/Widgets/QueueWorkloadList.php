<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Queue\Widgets;

use App\Modules\Admin\Data\QueueJobFlowData;
use App\Modules\Admin\Data\QueueMetricsData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Services\QueueMetrics;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Number;
use Override;

/**
 * The queues Horizon works, from `QueueMetrics`, as a list of strips: a dot of the queue's state and its name, how long
 * a new job waits against the queue's limit (a bar that is green within the limit, amber past
 * `NEAR_WAIT_LIMIT_PERCENT` of it and red once the wait passes it), and its pending jobs, the jobs running and its
 * processes. The most urgent queues come first. When Horizon's Redis does not answer, or there is no queue, the list
 * says so. It lives with its page, outside `Filament/Widgets/`, so the dashboard does not discover it.
 *
 * @phpstan-type QueueTone 'over'|'near'|'within'|'none'
 * @phpstan-type QueueFigure array{label: string, value: string, isZero: bool}
 * @phpstan-type QueueStrip array{name: string, tone: QueueTone, toneLabel: string, waitText: string, hasNoWait: bool, limitText: string, percent: int|null, figures: list<QueueFigure>}
 */
class QueueWorkloadList extends Widget
{
    /**
     * The share of the limit past which a wait is near its limit and its bar turns amber.
     */
    public const int NEAR_WAIT_LIMIT_PERCENT = 75;

    /**
     * The narrowest bar drawn for a queue that has waited at all, so a wait of a few seconds still shows its tone.
     */
    public const int MIN_WAIT_BAR_PERCENT = 3;

    /**
     * The order of the tones in the list, the most urgent first.
     *
     * @var array<QueueTone, int>
     */
    private const array TONE_ORDER = ['over' => 0, 'near' => 1, 'within' => 2, 'none' => 3];

    /**
     * The metrics come from Redis in a few calls, so the list renders with the page instead of popping in after it.
     */
    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected string $view = 'admin::filament.queue.queue-workload-list';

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

    /**
     * Whether Horizon's Redis answered, so there are queues to read.
     */
    public function isAvailable(): bool
    {
        return $this->queueMetrics()->available;
    }

    /**
     * One strip per queue, the most urgent first: over the limit, near it, within it and without a limit, and in each
     * tone the longest wait first. Horizon's workload names a queue without its connection, so two connections with a
     * queue of the same name are two strips. The jobs running come from the job flow, which counts them by queue name;
     * without it they are unknown.
     *
     * @return list<QueueStrip>
     */
    public function getQueues(): array
    {
        $processingByQueue = $this->jobFlow()?->processingByQueue;
        $queues = $this->queueMetrics()->queues;

        usort($queues, static fn (array $first, array $second): int => [self::TONE_ORDER[self::tone($first)], -$first['waitSeconds']]
            <=> [self::TONE_ORDER[self::tone($second)], -$second['waitSeconds']]);

        return array_map(
            fn (array $queue): array => $this->strip($queue, $processingByQueue === null ? null : ($processingByQueue[$queue['name']] ?? 0)),
            $queues,
        );
    }

    /**
     * The state of a queue's wait: over its limit, near it past `NEAR_WAIT_LIMIT_PERCENT`, within it, or none when
     * the queue has no limit.
     *
     * @param  array{waitSeconds: int, waitLimitSeconds: int|null, exceedsWaitLimit: bool}  $queue
     * @return QueueTone
     */
    private static function tone(array $queue): string
    {
        return match (true) {
            $queue['waitLimitSeconds'] === null || $queue['waitLimitSeconds'] <= 0 => 'none',
            $queue['exceedsWaitLimit'] => 'over',
            $queue['waitSeconds'] / $queue['waitLimitSeconds'] * 100 > self::NEAR_WAIT_LIMIT_PERCENT => 'near',
            default => 'within',
        };
    }

    /**
     * @param  array{name: string, pending: int, waitSeconds: int, processes: int, waitLimitSeconds: int|null, exceedsWaitLimit: bool}  $queue
     * @return QueueStrip
     */
    private function strip(array $queue, ?int $processing): array
    {
        $tone = self::tone($queue);
        $wait = QueueOverview::duration($queue['waitSeconds']);
        $hasNoWait = $queue['waitSeconds'] === 0;
        $limit = $queue['waitLimitSeconds'];

        return [
            'name' => $queue['name'],
            'tone' => $tone,
            'toneLabel' => TranslatedText::of("admin/queue.workload.tones.{$tone}"),
            'waitText' => match (true) {
                $hasNoWait => TranslatedText::of('admin/queue.workload.no_wait'),
                $tone === 'over' => TranslatedText::of('admin/queue.workload.over_limit_wait', ['wait' => $wait]),
                default => $wait,
            },
            'hasNoWait' => $hasNoWait,
            'limitText' => $tone === 'none'
                ? TranslatedText::of('admin/queue.workload.without_limit')
                : TranslatedText::of('admin/queue.workload.limit', ['limit' => QueueOverview::duration((int) $limit)]),
            'percent' => match (true) {
                $tone === 'none' => null,
                $hasNoWait => 0,
                default => max(self::MIN_WAIT_BAR_PERCENT, min(100, (int) round($queue['waitSeconds'] / (int) $limit * 100))),
            },
            'figures' => [
                $this->figure('pending', $queue['pending']),
                $this->figure('processing', $processing),
                $this->figure('processes', $queue['processes']),
            ],
        ];
    }

    /**
     * One of a queue's figures with its label; a dash when the figure is unknown.
     *
     * @return QueueFigure
     */
    private function figure(string $key, ?int $count): array
    {
        return [
            'label' => TranslatedText::of("admin/queue.workload.figures.{$key}"),
            'value' => $count === null ? '—' : (string) Number::format($count, locale: App::getLocale()),
            'isZero' => $count === 0,
        ];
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
