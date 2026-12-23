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
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Number;
use Override;

/**
 * The header of the queue page: Horizon's status once, as a badge, with its context under it (how many processes
 * work how many queues) or, when Horizon is paused, stopped or Redis does not answer, what that means and what to
 * do. Under it, the job flow: pending, running, completed and failed, the failed step in red when there is one and
 * linked to the failed jobs table of the same page. Without Redis there is no flow to show, so only the notice is
 * left. It lives with its page, outside `Filament/Widgets/`, so the dashboard does not discover it.
 *
 * @phpstan-type HeaderStatus array{label: string, icon: Heroicon, tone: 'success'|'warning'|'danger'|'gray'}
 * @phpstan-type FlowStep array{key: string, label: string, icon: Heroicon, value: string, captions: list<string>, isProblem: bool, url: string|null}
 */
class QueueOverview extends Widget
{
    /**
     * The anchor of the failed jobs table on the queue page.
     */
    public const string FAILED_JOBS_ANCHOR = 'failed-jobs';

    private const string HORIZON_COMMAND = 'php artisan horizon';

    private const string CONTINUE_COMMAND = 'php artisan horizon:continue';

    /**
     * The metrics come from Redis in a few calls, so the header renders with the page instead of popping in after it.
     */
    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected string $view = 'admin::filament.queue.queue-overview';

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
     * Horizon's status, unavailable when Redis does not answer.
     *
     * @return HeaderStatus
     */
    public function getStatus(): array
    {
        $status = $this->queueMetrics()->status;

        return [
            'label' => TranslatedText::of('admin/queue.header.statuses.'.($status ?? 'unavailable')),
            'icon' => match ($status) {
                QueueMetricsData::STATUS_RUNNING => Heroicon::OutlinedPlay,
                QueueMetricsData::STATUS_PAUSED => Heroicon::OutlinedPause,
                QueueMetricsData::STATUS_INACTIVE => Heroicon::OutlinedStop,
                default => Heroicon::OutlinedSignalSlash,
            },
            'tone' => match ($status) {
                QueueMetricsData::STATUS_RUNNING => 'success',
                QueueMetricsData::STATUS_PAUSED => 'warning',
                QueueMetricsData::STATUS_INACTIVE => 'danger',
                default => 'gray',
            },
        ];
    }

    /**
     * The line under the status: the processes and queues while Horizon runs; what is wrong and what to do otherwise.
     */
    public function getContext(): string
    {
        $queueMetricsData = $this->queueMetrics();
        $waiting = trans_choice('admin/queue.header.waiting', $queueMetricsData->pendingJobs, ['count' => $this->number($queueMetricsData->pendingJobs)]);

        return match ($queueMetricsData->status) {
            QueueMetricsData::STATUS_RUNNING => TranslatedText::of('admin/queue.header.context', [
                'processes' => trans_choice('admin/queue.header.processes', $this->processes()),
                'queues' => trans_choice('admin/queue.flow.pending.queues', \count($queueMetricsData->queues)),
            ]),
            QueueMetricsData::STATUS_PAUSED => TranslatedText::of('admin/queue.header.paused', ['waiting' => $waiting, 'command' => self::CONTINUE_COMMAND]),
            QueueMetricsData::STATUS_INACTIVE => TranslatedText::of('admin/queue.header.inactive', ['waiting' => $waiting, 'command' => self::HORIZON_COMMAND]),
            default => TranslatedText::of('admin/queue.header.unavailable'),
        };
    }

    /**
     * The four steps of the job flow, or none when Redis did not answer.
     *
     * @return list<FlowStep>
     */
    public function getFlowSteps(): array
    {
        $queueJobFlowData = $this->jobFlow();

        if (! $queueJobFlowData instanceof QueueJobFlowData) {
            return [];
        }

        $queueMetricsData = $this->queueMetrics();
        $pendingCaptions = [trans_choice('admin/queue.flow.pending.queues', \count($queueMetricsData->queues))];

        if ($queueMetricsData->longestWaitSeconds !== null && $queueMetricsData->longestWaitSeconds > 0) {
            $pendingCaptions[] = TranslatedText::of('admin/queue.flow.pending.longest_wait', ['time' => self::duration($queueMetricsData->longestWaitSeconds)]);
        }

        $completedCaptions = [TranslatedText::of('admin/queue.flow.completed.caption')];

        if ($queueMetricsData->jobsPerMinute !== null) {
            $completedCaptions[] = TranslatedText::of('admin/queue.flow.completed.per_minute', ['count' => $this->number($queueMetricsData->jobsPerMinute)]);
        }

        if ($this->silencesJobs()) {
            $completedCaptions[] = TranslatedText::of('admin/queue.flow.completed.without_silenced');
        }

        $hasFailures = $queueJobFlowData->failedInLastHour > 0;

        return [
            $this->step('pending', Heroicon::OutlinedInboxStack, $queueJobFlowData->pending, $pendingCaptions),
            $this->step('processing', Heroicon::OutlinedArrowPath, $queueJobFlowData->processing, [trans_choice('admin/queue.flow.processing.of_processes', $this->processes())]),
            $this->step('completed', Heroicon::OutlinedCheckCircle, $queueJobFlowData->completed, $completedCaptions),
            $this->step(
                'failed',
                Heroicon::OutlinedExclamationTriangle,
                $queueJobFlowData->failedInLastHour,
                [TranslatedText::of('admin/queue.flow.failed.caption')],
                isProblem: $hasFailures,
                url: $hasFailures ? '#'.self::FAILED_JOBS_ANCHOR : null,
            ),
        ];
    }

    /**
     * A wait in seconds, or in minutes (and the seconds left, when there are some) from one minute on.
     */
    public static function duration(int $seconds): string
    {
        return match (true) {
            $seconds < 60 => TranslatedText::of('admin/queue.seconds', ['seconds' => $seconds]),
            $seconds % 60 === 0 => TranslatedText::of('admin/queue.whole_minutes', ['minutes' => intdiv($seconds, 60)]),
            default => TranslatedText::of('admin/queue.minutes', ['minutes' => intdiv($seconds, 60), 'seconds' => $seconds % 60]),
        };
    }

    /**
     * @param  list<string>  $captions
     * @return FlowStep
     */
    private function step(string $key, Heroicon $icon, int $count, array $captions, bool $isProblem = false, ?string $url = null): array
    {
        return [
            'key' => $key,
            'label' => TranslatedText::of("admin/queue.flow.{$key}.title"),
            'icon' => $icon,
            'value' => $this->number($count),
            'captions' => $captions,
            'isProblem' => $isProblem,
            'url' => $url,
        ];
    }

    /**
     * Whether Horizon silences some jobs (`horizon.silenced` or `horizon.silenced_tags`). It leaves them out of its
     * completed jobs but counts them in the jobs per minute, so the completed step says they are missing.
     */
    private function silencesJobs(): bool
    {
        return config()->array('horizon.silenced', []) !== [] || config()->array('horizon.silenced_tags', []) !== [];
    }

    /**
     * The worker processes of every queue.
     */
    private function processes(): int
    {
        return array_sum(array_column($this->queueMetrics()->queues, 'processes'));
    }

    /**
     * The queue's metrics, read once per request.
     */
    private function queueMetrics(): QueueMetricsData
    {
        return $this->queueMetricsData ??= resolve(QueueMetrics::class)->current();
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

    private function number(int|float $count): string
    {
        $formattedCount = Number::format($count, maxPrecision: 1, locale: App::getLocale());

        return \is_string($formattedCount) ? $formattedCount : (string) $count;
    }
}
