<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets;

use App\Modules\Admin\Data\ScheduledTaskPeriodStatisticsData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\DrawsTrendLines;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget;
use App\Modules\Admin\Services\ScheduledTaskStatistics;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Number;
use Livewire\Attributes\Locked;
use Override;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

/**
 * The indicator cards of one scheduled task's detail page, in the dashboard's style, over the last 7 or 30 days:
 * the success rate, the average and slow-run duration, the memory, the runs with their failures and the last
 * failure. Every figure comes from `ScheduledTaskStatistics`; a period without runs shows '—'. The task id is
 * locked and the task is read again on every request.
 *
 * @phpstan-import-type Indicator from KeyIndicatorsWidget
 * @phpstan-import-type IndicatorFooter from KeyIndicatorsWidget
 */
class ScheduledTaskStatisticsOverview extends Widget
{
    use DrawsTrendLines;

    /**
     * The periods the switch offers, in days; the first one is the default.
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

    public int $days = self::PERIODS[0];

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The chosen period, or the default one when the request asked for any other.
     */
    public function period(): int
    {
        return \in_array($this->days, self::PERIODS, true) ? $this->days : self::PERIODS[0];
    }

    /**
     * The switch's options: each period in days with its label.
     *
     * @return array<int, string>
     */
    public function periodOptions(): array
    {
        return array_combine(self::PERIODS, array_map(
            static fn (int $days): string => TranslatedText::of("admin/monitoring.scheduled_tasks.detail.periods.last_{$days}_days"),
            self::PERIODS,
        ));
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
        $periodLabel = $this->periodOptions()[$days];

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

        $percentage = Number::percentage($statistics->successRate, maxPrecision: 1, locale: App::getLocale());

        return $this->indicator(
            key: 'success_rate',
            icon: Heroicon::OutlinedCheckBadge,
            value: \is_string($percentage) ? $percentage : $statistics->successRate.'%',
            caption: $periodLabel,
            footer: [
                'text' => TranslatedText::of('admin/monitoring.scheduled_tasks.detail.statistics.success_rate.caption', [
                    'finished' => $this->number($statistics->runs - $statistics->failures),
                    'runs' => $this->number($statistics->runs),
                ]),
                'tone' => $statistics->failures > 0 ? 'danger' : 'success',
                'icon' => $statistics->failures > 0 ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedCheckCircle,
            ],
        );
    }

    /**
     * @return Indicator
     */
    private function runtimeIndicator(ScheduledTaskPeriodStatisticsData $statistics, string $periodLabel): array
    {
        if ($statistics->averageRuntimeInSeconds === null || $statistics->p95RuntimeInSeconds === null) {
            return $this->emptyIndicator('runtime', Heroicon::OutlinedClock, $periodLabel);
        }

        return $this->indicator(
            key: 'runtime',
            icon: Heroicon::OutlinedClock,
            value: ScheduledTasksTable::duration($statistics->averageRuntimeInSeconds),
            caption: $periodLabel,
            footer: [
                'text' => TranslatedText::of('admin/monitoring.scheduled_tasks.detail.statistics.runtime.caption', [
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
            return $this->emptyIndicator('memory', Heroicon::OutlinedCpuChip, $periodLabel);
        }

        return $this->indicator(
            key: 'memory',
            icon: Heroicon::OutlinedCpuChip,
            value: Number::fileSize($statistics->averageMemoryInBytes, maxPrecision: 1),
            caption: $periodLabel,
            footer: [
                'text' => TranslatedText::of('admin/monitoring.scheduled_tasks.detail.statistics.memory.caption', [
                    'max' => Number::fileSize($statistics->maxMemoryInBytes, maxPrecision: 1),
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
        $hasFailures = $statistics->failures > 0;

        return $this->indicator(
            key: 'runs',
            icon: Heroicon::OutlinedPlayCircle,
            value: $this->number($statistics->runs),
            caption: $periodLabel,
            footer: [
                'text' => trans_choice('admin/monitoring.scheduled_tasks.detail.statistics.runs.caption', $statistics->failures, [
                    'count' => $this->number($statistics->failures),
                ]),
                'tone' => $hasFailures ? 'danger' : 'gray',
                'icon' => $hasFailures ? Heroicon::OutlinedXCircle : Heroicon::OutlinedCheckCircle,
            ],
            trend: $runsTrend,
        );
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
                value: TranslatedText::of('admin/monitoring.scheduled_tasks.detail.statistics.empty'),
                caption: $periodLabel,
                footer: [
                    'text' => TranslatedText::of('admin/monitoring.scheduled_tasks.detail.statistics.last_failure.none'),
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
            caption: $lastFailedAt->translatedFormat(TranslatedText::of('admin/monitoring.scheduled_tasks.date_format')),
            footer: [
                'text' => $statistics->lastFailureMessage ?? TranslatedText::of('admin/monitoring.scheduled_tasks.statuses.failed'),
                'tone' => 'danger',
                'icon' => Heroicon::OutlinedXCircle,
            ],
        );
    }

    /**
     * A card whose figure the period has no run to read from.
     *
     * @return Indicator
     */
    private function emptyIndicator(string $key, Heroicon $icon, string $periodLabel): array
    {
        return $this->indicator(
            key: $key,
            icon: $icon,
            value: TranslatedText::of('admin/monitoring.scheduled_tasks.detail.statistics.empty'),
            caption: $periodLabel,
            footer: [
                'text' => TranslatedText::of('admin/monitoring.scheduled_tasks.detail.statistics.no_runs'),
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
            'label' => TranslatedText::of("admin/monitoring.scheduled_tasks.detail.statistics.{$key}.title"),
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

    private function number(int $count): string
    {
        $formattedCount = Number::format($count, locale: App::getLocale());

        return \is_string($formattedCount) ? $formattedCount : (string) $count;
    }
}
