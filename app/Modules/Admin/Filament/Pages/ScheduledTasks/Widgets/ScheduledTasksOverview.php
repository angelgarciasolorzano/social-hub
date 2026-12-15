<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets;

use App\Modules\Admin\Data\ScheduledTasksSummaryData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\DrawsTrendLines;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Number;
use Override;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

/**
 * The cards above the scheduled tasks table, in the dashboard's style: the monitored tasks, the runs of the last
 * day, the failures and the late tasks, and the next task due. Failures turn red and late tasks amber only when
 * there is one; otherwise their footer stays neutral. It lives with its page, outside `Filament/Widgets/`, so the
 * dashboard does not discover it.
 *
 * @phpstan-import-type Indicator from KeyIndicatorsWidget
 * @phpstan-import-type IndicatorFooter from KeyIndicatorsWidget
 */
class ScheduledTasksOverview extends Widget
{
    use DrawsTrendLines;

    /**
     * The summary takes a few queries, so the cards render with the page instead of popping in after it.
     */
    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected string $view = 'admin::filament.scheduled-tasks.scheduled-tasks-overview';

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
        $scheduledTasksSummaryData = resolve(ScheduledTaskMonitor::class)->summary();

        return [
            $this->monitoredIndicator($scheduledTasksSummaryData),
            $this->runsIndicator($scheduledTasksSummaryData),
            $this->failuresIndicator($scheduledTasksSummaryData),
            $this->lateIndicator($scheduledTasksSummaryData),
            $this->nextIndicator($scheduledTasksSummaryData),
        ];
    }

    /**
     * @return Indicator
     */
    private function monitoredIndicator(ScheduledTasksSummaryData $scheduledTasksSummaryData): array
    {
        return $this->indicator(
            key: 'monitored',
            icon: Heroicon::OutlinedClipboardDocumentList,
            value: $this->number($scheduledTasksSummaryData->monitoredCount),
            caption: TranslatedText::of('admin/monitoring.scheduled_tasks.overview.monitored.caption'),
            trend: null,
            footer: [
                'text' => trans_choice('admin/monitoring.scheduled_tasks.overview.monitored.never_ran', $scheduledTasksSummaryData->neverRanCount),
                'tone' => 'gray',
                'icon' => $scheduledTasksSummaryData->neverRanCount > 0 ? Heroicon::OutlinedPauseCircle : Heroicon::OutlinedCheckCircle,
            ],
        );
    }

    /**
     * @return Indicator
     */
    private function runsIndicator(ScheduledTasksSummaryData $scheduledTasksSummaryData): array
    {
        return $this->indicator(
            key: 'runs',
            icon: Heroicon::OutlinedPlayCircle,
            value: $this->number($scheduledTasksSummaryData->runsInLastDay),
            caption: TranslatedText::of('admin/monitoring.scheduled_tasks.overview.runs.caption'),
            trend: $scheduledTasksSummaryData->runsTrend,
            footer: [
                'text' => TranslatedText::of('admin/monitoring.scheduled_tasks.overview.trend'),
                'tone' => 'gray',
                'icon' => Heroicon::OutlinedChartBar,
            ],
        );
    }

    /**
     * @return Indicator
     */
    private function failuresIndicator(ScheduledTasksSummaryData $scheduledTasksSummaryData): array
    {
        $hasFailures = $scheduledTasksSummaryData->failuresInLastWeek > 0;

        return $this->indicator(
            key: 'failures',
            icon: Heroicon::OutlinedExclamationTriangle,
            value: $this->number($scheduledTasksSummaryData->failuresInLastWeek),
            caption: TranslatedText::of('admin/monitoring.scheduled_tasks.overview.failures.caption'),
            trend: $scheduledTasksSummaryData->failuresTrend,
            footer: [
                'text' => $hasFailures
                    ? trans_choice('admin/monitoring.scheduled_tasks.overview.failures.some', $scheduledTasksSummaryData->failedTaskCount)
                    : TranslatedText::of('admin/monitoring.scheduled_tasks.overview.failures.none'),
                'tone' => $hasFailures ? 'danger' : 'gray',
                'icon' => $hasFailures ? Heroicon::OutlinedXCircle : Heroicon::OutlinedCheckCircle,
            ],
        );
    }

    /**
     * @return Indicator
     */
    private function lateIndicator(ScheduledTasksSummaryData $scheduledTasksSummaryData): array
    {
        $hasLateTasks = $scheduledTasksSummaryData->lateCount > 0;

        return $this->indicator(
            key: 'late',
            icon: Heroicon::OutlinedClock,
            value: $this->number($scheduledTasksSummaryData->lateCount),
            caption: TranslatedText::of('admin/monitoring.scheduled_tasks.overview.late.caption'),
            trend: null,
            footer: [
                'text' => TranslatedText::of($hasLateTasks
                    ? 'admin/monitoring.scheduled_tasks.overview.late.some'
                    : 'admin/monitoring.scheduled_tasks.overview.late.none'),
                'tone' => $hasLateTasks ? 'warning' : 'gray',
                'icon' => $hasLateTasks ? Heroicon::OutlinedExclamationCircle : Heroicon::OutlinedCheckCircle,
            ],
        );
    }

    /**
     * How long until the next task is due, its name and the exact time.
     *
     * @return Indicator
     */
    private function nextIndicator(ScheduledTasksSummaryData $scheduledTasksSummaryData): array
    {
        if ($scheduledTasksSummaryData->nextTaskName === null || $scheduledTasksSummaryData->nextRunAt === null) {
            return $this->indicator(
                key: 'next',
                icon: Heroicon::OutlinedForward,
                value: '—',
                caption: TranslatedText::of('admin/monitoring.scheduled_tasks.overview.next.none'),
                trend: null,
                footer: ['text' => TranslatedText::of('admin/monitoring.scheduled_tasks.never'), 'tone' => 'gray', 'icon' => Heroicon::OutlinedCalendar],
            );
        }

        $nextRunAt = CarbonImmutable::parse($scheduledTasksSummaryData->nextRunAt);

        return $this->indicator(
            key: 'next',
            icon: Heroicon::OutlinedForward,
            value: $nextRunAt->diffForHumans(),
            caption: ScheduledTasksTable::taskLabel(new MonitoredScheduledTask(['name' => $scheduledTasksSummaryData->nextTaskName])),
            trend: null,
            footer: [
                'text' => $nextRunAt->translatedFormat(TranslatedText::of('admin/monitoring.scheduled_tasks.date_format')),
                'tone' => 'gray',
                'icon' => Heroicon::OutlinedCalendar,
            ],
        );
    }

    /**
     * One card in the shape the dashboard's indicator card expects.
     *
     * @param  list<float>|null  $trend
     * @param  IndicatorFooter  $footer
     * @return Indicator
     */
    private function indicator(string $key, Heroicon $icon, string $value, string $caption, ?array $trend, array $footer): array
    {
        return [
            'key' => $key,
            'label' => TranslatedText::of("admin/monitoring.scheduled_tasks.overview.{$key}.title"),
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
