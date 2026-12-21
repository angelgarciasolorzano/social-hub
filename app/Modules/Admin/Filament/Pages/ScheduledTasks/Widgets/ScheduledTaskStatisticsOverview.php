<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets;

use App\Modules\Admin\Data\ScheduledTaskPeriodStatisticsData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\DrawsTrendLines;
use App\Modules\Admin\Filament\Concerns\FormatsLocalizedNumbers;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget;
use App\Modules\Admin\Services\ScheduledTaskStatistics;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Override;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

/**
 * The indicator cards of one scheduled task's detail page, in the dashboard's style, over the last 7 or 30 days
 * (the page chooses the period and passes it in `days`): the success rate, the average and slow-run duration, the
 * memory, the runs with their failures and the ones that never happened, and the last failure. Every figure comes from `ScheduledTaskStatistics`; a
 * period without runs shows '—'. The task id is locked and the task is read again on every request.
 *
 * @phpstan-import-type Indicator from KeyIndicatorsWidget
 * @phpstan-import-type IndicatorFooter from KeyIndicatorsWidget
 */
class ScheduledTaskStatisticsOverview extends Widget
{
    use DrawsTrendLines;
    use FormatsLocalizedNumbers;

    /**
     * The periods the page offers, in days; the first one is the default.
     *
     * @var list<int>
     */
    public const array PERIODS = [7, 30];

    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected string $view = 'admin::filament.scheduled-tasks.scheduled-task-statistics';

    #[Locked]
    public int $taskId;

    #[Reactive]
    public int $days = self::PERIODS[0];

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The chosen period, or the default one when the page passes any other.
     */
    public function period(): int
    {
        return \in_array($this->days, self::PERIODS, true) ? $this->days : self::PERIODS[0];
    }

    /**
     * The five cards, in the order the page shows them.
     *
     * @return list<Indicator>
     */
    public function getIndicators(): array
    {
        $monitoredScheduledTask = MonitoredScheduledTask::query()->findOrFail($this->taskId);
        $scheduledTaskStatistics = resolve(ScheduledTaskStatistics::class);
        $days = $this->period();
        $scheduledTaskPeriodStatisticsData = $scheduledTaskStatistics->forPeriod($monitoredScheduledTask, $days);
        $periodLabel = TranslatedText::of("admin/scheduled-tasks.detail.periods.last_{$days}_days");

        $runsTrend = array_map(
            static fn (array $dailyRunCount): float => (float) ($dailyRunCount['finished'] + $dailyRunCount['failed']),
            $scheduledTaskStatistics->dailyRunCounts($monitoredScheduledTask, $days),
        );

        return [
            $this->successRateIndicator($scheduledTaskPeriodStatisticsData, $periodLabel),
            $this->runtimeIndicator($scheduledTaskPeriodStatisticsData, $periodLabel),
            $this->memoryIndicator($scheduledTaskPeriodStatisticsData, $periodLabel),
            $this->runsIndicator($scheduledTaskPeriodStatisticsData, $periodLabel, $runsTrend),
            $this->lastFailureIndicator($scheduledTaskPeriodStatisticsData, $periodLabel),
        ];
    }

    /**
     * @return Indicator
     */
    private function successRateIndicator(ScheduledTaskPeriodStatisticsData $statistics, string $periodLabel): array
    {
        if ($statistics->successRate === null) {
            return $this->emptyIndicator('success_rate', Heroicon::OutlinedCheckBadge, $periodLabel);
        }

        return $this->indicator(
            key: 'success_rate',
            icon: Heroicon::OutlinedCheckBadge,
            value: self::formattedPercentage($statistics->successRate),
            caption: $periodLabel,
            footer: [
                'text' => $this->withMissedRuns(TranslatedText::of('admin/scheduled-tasks.detail.statistics.success_rate.caption', [
                    'finished' => self::formattedNumber($statistics->runs - $statistics->failures),
                    'runs' => self::formattedNumber($statistics->runs),
                ]), $statistics),
                'tone' => match (true) {
                    $statistics->failures > 0 => 'danger',
                    $statistics->missed > 0 => 'warning',
                    default => 'success',
                },
                'icon' => $statistics->failures > 0 || $statistics->missed > 0 ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedCheckCircle,
            ],
        );
    }

    /**
     * @return Indicator
     */
    private function runtimeIndicator(ScheduledTaskPeriodStatisticsData $statistics, string $periodLabel): array
    {
        if ($statistics->averageRuntimeInSeconds === null || $statistics->p95RuntimeInSeconds === null) {
            return $this->emptyIndicator('runtime', Heroicon::OutlinedClock, $periodLabel, hasRuns: $statistics->runs > 0);
        }

        return $this->indicator(
            key: 'runtime',
            icon: Heroicon::OutlinedClock,
            value: ScheduledTasksTable::duration($statistics->averageRuntimeInSeconds),
            caption: $periodLabel,
            footer: [
                'text' => TranslatedText::of('admin/scheduled-tasks.detail.statistics.runtime.caption', [
                    'p95' => ScheduledTasksTable::duration($statistics->p95RuntimeInSeconds),
                ]),
                'tone' => 'gray',
                'icon' => Heroicon::OutlinedBolt,
            ],
        );
    }

    /**
     * @return Indicator
     */
    private function memoryIndicator(ScheduledTaskPeriodStatisticsData $statistics, string $periodLabel): array
    {
        if ($statistics->averageMemoryInBytes === null || $statistics->maxMemoryInBytes === null) {
            return $this->emptyIndicator('memory', Heroicon::OutlinedCpuChip, $periodLabel, hasRuns: $statistics->runs > 0);
        }

        return $this->indicator(
            key: 'memory',
            icon: Heroicon::OutlinedCpuChip,
            value: self::formattedFileSize($statistics->averageMemoryInBytes),
            caption: $periodLabel,
            footer: [
                'text' => TranslatedText::of('admin/scheduled-tasks.detail.statistics.memory.caption', [
                    'max' => self::formattedFileSize($statistics->maxMemoryInBytes),
                ]),
                'tone' => 'gray',
                'icon' => Heroicon::OutlinedArrowTrendingUp,
            ],
        );
    }

    /**
     * @param  list<float>  $runsTrend
     * @return Indicator
     */
    private function runsIndicator(ScheduledTaskPeriodStatisticsData $statistics, string $periodLabel, array $runsTrend): array
    {
        return $this->indicator(
            key: 'runs',
            icon: Heroicon::OutlinedPlayCircle,
            value: self::formattedNumber($statistics->runs),
            caption: $periodLabel,
            footer: [
                'text' => $this->withMissedRuns(trans_choice('admin/scheduled-tasks.detail.statistics.runs.caption', $statistics->failures, [
                    'count' => self::formattedNumber($statistics->failures),
                ]), $statistics),
                'tone' => match (true) {
                    $statistics->failures > 0 => 'danger',
                    $statistics->missed > 0 => 'warning',
                    default => 'gray',
                },
                'icon' => match (true) {
                    $statistics->failures > 0 => Heroicon::OutlinedXCircle,
                    $statistics->missed > 0 => Heroicon::OutlinedExclamationTriangle,
                    default => Heroicon::OutlinedCheckCircle,
                },
            ],
            trend: $runsTrend,
        );
    }

    /**
     * The text followed by how many times the task was due and never ran, when there is any.
     */
    private function withMissedRuns(string $text, ScheduledTaskPeriodStatisticsData $statistics): string
    {
        return $statistics->missed === 0 ? $text : $text.' · '.trans_choice('admin/scheduled-tasks.detail.statistics.missed', $statistics->missed, [
            'count' => self::formattedNumber($statistics->missed),
        ]);
    }

    /**
     * How long ago the task last failed in the period, with its message.
     *
     * @return Indicator
     */
    private function lastFailureIndicator(ScheduledTaskPeriodStatisticsData $statistics, string $periodLabel): array
    {
        if ($statistics->lastFailedAt === null) {
            return $this->indicator(
                key: 'last_failure',
                icon: Heroicon::OutlinedExclamationTriangle,
                value: TranslatedText::of('admin/scheduled-tasks.detail.statistics.empty'),
                caption: $periodLabel,
                footer: [
                    'text' => TranslatedText::of('admin/scheduled-tasks.detail.statistics.last_failure.none'),
                    'tone' => 'success',
                    'icon' => Heroicon::OutlinedCheckCircle,
                ],
            );
        }

        $lastFailedAt = CarbonImmutable::parse($statistics->lastFailedAt);

        return $this->indicator(
            key: 'last_failure',
            icon: Heroicon::OutlinedExclamationTriangle,
            value: $lastFailedAt->diffForHumans(),
            caption: $lastFailedAt->translatedFormat(TranslatedText::of('admin/scheduled-tasks.date_format')),
            footer: [
                'text' => $statistics->lastFailureMessage ?? TranslatedText::of('admin/scheduled-tasks.statuses.failed'),
                'tone' => 'danger',
                'icon' => Heroicon::OutlinedXCircle,
            ],
        );
    }

    /**
     * A card without a figure: the period has no runs, or none of its runs recorded it.
     *
     * @return Indicator
     */
    private function emptyIndicator(string $key, Heroicon $icon, string $periodLabel, bool $hasRuns = false): array
    {
        return $this->indicator(
            key: $key,
            icon: $icon,
            value: TranslatedText::of('admin/scheduled-tasks.detail.statistics.empty'),
            caption: $periodLabel,
            footer: [
                'text' => TranslatedText::of($hasRuns
                    ? "admin/scheduled-tasks.detail.statistics.{$key}.no_data"
                    : 'admin/scheduled-tasks.detail.statistics.no_runs'),
                'tone' => 'gray',
                'icon' => Heroicon::OutlinedMinusCircle,
            ],
        );
    }

    /**
     * One card in the shape the dashboard's indicator card expects.
     *
     * @param  IndicatorFooter  $footer
     * @param  list<float>|null  $trend
     * @return Indicator
     */
    private function indicator(string $key, Heroicon $icon, string $value, string $caption, array $footer, ?array $trend = null): array
    {
        return [
            'key' => $key,
            'label' => TranslatedText::of("admin/scheduled-tasks.detail.statistics.{$key}.title"),
            'icon' => $icon,
            'value' => $value,
            'caption' => $caption,
            'url' => null,
            'trend' => $trend,
            'trendPoints' => $trend === null ? null : self::trendPoints($trend),
            'footer' => $footer,
            'actionLabel' => null,
        ];
    }
}
