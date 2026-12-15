<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Queue\Widgets;

use App\Modules\Admin\Data\QueueMetricsData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\DrawsTrendLines;
use App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget;
use App\Modules\Admin\Services\QueueMetrics;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Number;
use Override;

/**
 * The cards above the queue page's tables, in the dashboard's style: Horizon's status, the pending jobs, the longest
 * wait, the jobs per minute and the jobs that failed in the last day. The wait turns amber when it is over its
 * queue's limit and the failures red when there is one. When Horizon's Redis does not answer, the Horizon cards say
 * so and the failed jobs, read from the database, are still counted. It lives with its page, outside
 * `Filament/Widgets/`, so the dashboard does not discover it.
 *
 * @phpstan-import-type Indicator from KeyIndicatorsWidget
 * @phpstan-import-type IndicatorFooter from KeyIndicatorsWidget
 */
class QueueOverview extends Widget
{
    use DrawsTrendLines;

    private const string NO_VALUE = '—';

    /**
     * The footer tone of each Horizon status.
     *
     * @var array<QueueMetricsData::STATUS_*, 'success'|'warning'|'danger'>
     */
    private const array STATUS_TONES = [
        QueueMetricsData::STATUS_RUNNING => 'success',
        QueueMetricsData::STATUS_PAUSED => 'warning',
        QueueMetricsData::STATUS_INACTIVE => 'danger',
    ];

    /**
     * The metrics come from Redis in a few calls, so the cards render with the page instead of popping in after it.
     */
    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected string $view = 'admin::filament.queue.queue-overview';

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The five cards, in the order the page shows them.
     *
     * @return list<Indicator>
     */
    public function getIndicators(): array
    {
        $queueMetricsData = resolve(QueueMetrics::class)->current();

        return [
            $this->statusIndicator($queueMetricsData),
            $this->pendingIndicator($queueMetricsData),
            $this->waitIndicator($queueMetricsData),
            $this->throughputIndicator($queueMetricsData),
            $this->failedIndicator($queueMetricsData),
        ];
    }

    /**
     * A wait in seconds, or in minutes (and the seconds left, when there are some) from one minute on.
     */
    public static function duration(int $seconds): string
    {
        return match (true) {
            $seconds < 60 => TranslatedText::of('admin/monitoring.queue.seconds', ['seconds' => $seconds]),
            $seconds % 60 === 0 => TranslatedText::of('admin/monitoring.queue.whole_minutes', ['minutes' => intdiv($seconds, 60)]),
            default => TranslatedText::of('admin/monitoring.queue.minutes', ['minutes' => intdiv($seconds, 60), 'seconds' => $seconds % 60]),
        };
    }

    /**
     * @return Indicator
     */
    private function statusIndicator(QueueMetricsData $queueMetricsData): array
    {
        $statusLabel = TranslatedText::of('admin/monitoring.queue.statuses.'.($queueMetricsData->status ?? 'unavailable'));

        return $this->indicator(
            key: 'status',
            icon: Heroicon::OutlinedServerStack,
            value: $statusLabel,
            caption: TranslatedText::of('admin/monitoring.queue.overview.status.caption'),
            footer: $queueMetricsData->status === null
                ? $this->unavailableFooter()
                : [
                    'text' => $statusLabel,
                    'tone' => self::STATUS_TONES[$queueMetricsData->status],
                    'icon' => $queueMetricsData->status === QueueMetricsData::STATUS_RUNNING ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedExclamationCircle,
                ],
        );
    }

    /**
     * @return Indicator
     */
    private function pendingIndicator(QueueMetricsData $queueMetricsData): array
    {
        return $this->indicator(
            key: 'pending',
            icon: Heroicon::OutlinedInboxStack,
            value: $queueMetricsData->available ? $this->number($queueMetricsData->pendingJobs) : self::NO_VALUE,
            caption: TranslatedText::of('admin/monitoring.queue.overview.pending.caption'),
            footer: $queueMetricsData->available
                ? ['text' => trans_choice('admin/monitoring.queue.overview.pending.queues', \count($queueMetricsData->queues)), 'tone' => 'gray', 'icon' => Heroicon::OutlinedQueueList]
                : $this->unavailableFooter(),
        );
    }

    /**
     * @return Indicator
     */
    private function waitIndicator(QueueMetricsData $queueMetricsData): array
    {
        $hasWait = $queueMetricsData->longestWaitQueue !== null && $queueMetricsData->longestWaitSeconds !== null;
        $waitLimitSeconds = $hasWait ? $this->waitLimitOf($queueMetricsData, $queueMetricsData->longestWaitQueue) : null;

        return $this->indicator(
            key: 'wait',
            icon: Heroicon::OutlinedClock,
            value: $hasWait ? self::duration($queueMetricsData->longestWaitSeconds) : self::NO_VALUE,
            caption: $hasWait
                ? TranslatedText::of('admin/monitoring.queue.overview.wait.caption', ['queue' => $queueMetricsData->longestWaitQueue])
                : TranslatedText::of('admin/monitoring.queue.overview.wait.none'),
            footer: match (true) {
                ! $queueMetricsData->available => $this->unavailableFooter(),
                $queueMetricsData->longestWaitExceedsLimit => [
                    'text' => TranslatedText::of('admin/monitoring.queue.overview.wait.over_limit', ['seconds' => $waitLimitSeconds ?? 0]),
                    'tone' => 'warning',
                    'icon' => Heroicon::OutlinedExclamationTriangle,
                ],
                default => ['text' => TranslatedText::of('admin/monitoring.queue.overview.wait.within_limit'), 'tone' => 'gray', 'icon' => Heroicon::OutlinedCheckCircle],
            },
        );
    }

    /**
     * @return Indicator
     */
    private function throughputIndicator(QueueMetricsData $queueMetricsData): array
    {
        return $this->indicator(
            key: 'throughput',
            icon: Heroicon::OutlinedBolt,
            value: $queueMetricsData->jobsPerMinute === null ? self::NO_VALUE : $this->number((int) round($queueMetricsData->jobsPerMinute)),
            caption: TranslatedText::of('admin/monitoring.queue.overview.throughput.caption'),
            footer: $queueMetricsData->available
                ? ['text' => TranslatedText::of('admin/monitoring.queue.overview.throughput.footer'), 'tone' => 'gray', 'icon' => Heroicon::OutlinedChartBar]
                : $this->unavailableFooter(),
        );
    }

    /**
     * @return Indicator
     */
    private function failedIndicator(QueueMetricsData $queueMetricsData): array
    {
        $hasFailures = $queueMetricsData->failedJobsInLastDay > 0;

        return $this->indicator(
            key: 'failed',
            icon: Heroicon::OutlinedExclamationTriangle,
            value: $this->number($queueMetricsData->failedJobsInLastDay),
            caption: TranslatedText::of('admin/monitoring.queue.overview.failed.caption'),
            footer: [
                'text' => $hasFailures
                    ? trans_choice('admin/monitoring.queue.overview.failed.some', $queueMetricsData->failedJobsInLastDay)
                    : TranslatedText::of('admin/monitoring.queue.overview.failed.none'),
                'tone' => $hasFailures ? 'danger' : 'gray',
                'icon' => $hasFailures ? Heroicon::OutlinedXCircle : Heroicon::OutlinedCheckCircle,
            ],
        );
    }

    /**
     * @return IndicatorFooter
     */
    private function unavailableFooter(): array
    {
        return [
            'text' => TranslatedText::of('admin/monitoring.queue.statuses.unavailable'),
            'tone' => 'warning',
            'icon' => Heroicon::OutlinedSignalSlash,
        ];
    }

    private function waitLimitOf(QueueMetricsData $queueMetricsData, string $queueName): ?int
    {
        foreach ($queueMetricsData->queues as $queue) {
            if ($queue['name'] === $queueName) {
                return $queue['waitLimitSeconds'];
            }
        }

        return null;
    }

    /**
     * One card in the shape the dashboard's indicator card expects, without a trend line.
     *
     * @param  IndicatorFooter  $footer
     * @return Indicator
     */
    private function indicator(string $key, Heroicon $icon, string $value, string $caption, array $footer): array
    {
        return [
            'key' => $key,
            'label' => TranslatedText::of("admin/monitoring.queue.overview.{$key}.title"),
            'icon' => $icon,
            'value' => $value,
            'caption' => $caption,
            'url' => null,
            'trend' => null,
            'trendPoints' => null,
            'footer' => $footer,
            'actionLabel' => null,
        ];
    }

    private function number(int $count): string
    {
        $formattedCount = Number::format($count, locale: App::getLocale());

        return \is_string($formattedCount) ? $formattedCount : (string) $count;
    }
}
