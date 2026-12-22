<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Health\Widgets;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\HealthCheckStatus;
use App\Modules\Admin\Services\HealthCheckAvailability;
use App\Modules\Admin\Services\HealthCheckHistory;
use App\Modules\Admin\Services\HealthCheckStatusGroups;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Number;
use Livewire\Attributes\Locked;
use Override;

/**
 * The uptime of one health check's detail page: the share of OK runs over the last 24 hours, 7 days and 30 days, the
 * failed runs of the 24 hours and how the 7 and 30 days compare with the same days before them, then one mark per day
 * of the last 30 days with its share and its healthy, failed and warned runs, how many of those days had failures and
 * the longest outage of the last 7 days. The 7 and 30 days count whole days, today included, from the daily
 * summaries and the history. A day without runs that count shows as 'No data', never as a failure, and a period
 * without them shows '—' and no comparison. The check's name is locked.
 *
 * @phpstan-import-type AvailabilityDay from HealthCheckAvailability
 *
 * @phpstan-type FigureNote array{text: string, tone: 'success'|'danger'|'warning'|'gray'}
 * @phpstan-type UptimeFigure array{label: string, value: string, footer: array{text: string, tone: 'success'|'danger'|'warning'|'gray', icon: Heroicon}, note: FigureNote|null}
 * @phpstan-type DayMark array{date: string, result: array{label: string, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'}, details: list<string>}
 */
class HealthCheckOverview extends Widget
{
    /**
     * The days the strip shows, today included.
     */
    public const int STRIP_DAYS = 30;

    /**
     * The days of the shorter figure that compares with the days before it, today included.
     */
    private const int WEEK_DAYS = 7;

    /**
     * The uptime, in percent, from which a figure shows as healthy; below `WARNING_UPTIME` it shows as failing.
     */
    private const float HEALTHY_UPTIME = 99.0;

    private const float WARNING_UPTIME = 95.0;

    /**
     * The parts a duration is written with, such as '2 hours 10 minutes'.
     */
    private const int DURATION_PARTS = 2;

    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected string $view = 'admin::filament.health.health-check-overview';

    #[Locked]
    public string $checkName;

    /**
     * The days of the strip and of the period before it, the oldest first, read once per request.
     *
     * @var list<AvailabilityDay>|null
     */
    private ?array $availabilityDays = null;

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The uptime of the last 24 hours, 7 days and 30 days, in that order.
     *
     * @return list<UptimeFigure>
     */
    public function uptimeFigures(): array
    {
        $runCounts = resolve(HealthCheckHistory::class)->runCounts($this->checkName, 24);
        $runs = array_sum($runCounts);
        $failedRuns = $this->failedRuns($runCounts);
        $days = $this->availabilityDays();
        $weekPercentage = $this->percentageOf(\array_slice($days, -self::WEEK_DAYS));
        $monthPercentage = $this->percentageOf(\array_slice($days, -self::STRIP_DAYS));

        return [
            $this->uptimeFigure('uptime_24_hours', $runs === 0 ? null : round(($runCounts[HealthCheckStatus::Ok->value] ?? 0) / $runs * 100, 1), $runs === 0 ? null : [
                'text' => trans_choice('admin/health.detail.overview.failed_runs', $failedRuns, ['count' => $failedRuns]),
                'tone' => $failedRuns > 0 ? 'danger' : 'gray',
            ]),
            $this->uptimeFigure('uptime_7_days', $weekPercentage, $this->trend(
                $weekPercentage,
                $this->percentageOf(\array_slice($days, -2 * self::WEEK_DAYS, self::WEEK_DAYS)),
            )),
            $this->uptimeFigure('uptime_30_days', $monthPercentage, $this->trend(
                $monthPercentage,
                $this->percentageOf(\array_slice($days, 0, self::STRIP_DAYS)),
            )),
        ];
    }

    /**
     * One mark per day of the last `STRIP_DAYS` days, the oldest first, in the shape the run strip expects.
     *
     * @return list<DayMark>
     */
    public function dayMarks(): array
    {
        $dateFormat = TranslatedText::of('admin/monitoring.digest.date_format');

        return array_map(
            fn (array $day): array => $this->dayMark($day, $dateFormat),
            \array_slice($this->availabilityDays(), -self::STRIP_DAYS),
        );
    }

    /**
     * How many days of the strip had failures, and the longest outage of the last 7 days or that there was none.
     *
     * @return list<string>
     */
    public function footnotes(): array
    {
        $daysWithFailures = \count(array_filter(
            \array_slice($this->availabilityDays(), -self::STRIP_DAYS),
            fn (array $day): bool => $this->failedRuns($day['statusCounts']) > 0,
        ));
        $longestOutage = resolve(HealthCheckStatusGroups::class)->summary($this->checkName, self::WEEK_DAYS)['longestOutage'];

        return [
            trans_choice('admin/health.detail.availability.days_with_failures', $daysWithFailures, ['count' => $daysWithFailures]),
            $longestOutage === null
                ? TranslatedText::of('admin/health.detail.availability.no_outages')
                : TranslatedText::of('admin/health.detail.availability.longest_outage', [
                    'duration' => CarbonInterval::seconds(max(60, $longestOutage['durationSeconds']))->cascade()->forHumans(['parts' => self::DURATION_PARTS]),
                ]),
        ];
    }

    /**
     * @return list<AvailabilityDay>
     */
    private function availabilityDays(): array
    {
        $today = CarbonImmutable::today();

        return $this->availabilityDays ??= resolve(HealthCheckAvailability::class)
            ->days($this->checkName, $today->subDays(2 * self::STRIP_DAYS - 1), $today);
    }

    /**
     * The share of OK runs over the days, from 0 to 100 with one decimal, or null when no run counts.
     *
     * @param  list<AvailabilityDay>  $days
     */
    private function percentageOf(array $days): ?float
    {
        $runs = 0;
        $okRuns = 0;

        foreach ($days as $day) {
            $runs += array_sum($day['statusCounts']) - ($day['statusCounts'][HealthCheckStatus::Skipped->value] ?? 0);
            $okRuns += $day['statusCounts'][HealthCheckStatus::Ok->value] ?? 0;
        }

        return $runs > 0 ? round($okRuns / $runs * 100, 1) : null;
    }

    /**
     * How the period compares with the one before it, in percentage points, or null when either has no runs.
     *
     * @return FigureNote|null
     */
    private function trend(?float $percentage, ?float $previousPercentage): ?array
    {
        if ($percentage === null || $previousPercentage === null) {
            return null;
        }

        $points = round($percentage - $previousPercentage, 1);

        if ($points === 0.0) {
            return ['text' => TranslatedText::of('admin/health.detail.overview.trend_same'), 'tone' => 'gray'];
        }

        return [
            'text' => trans_choice($points > 0 ? 'admin/health.detail.overview.trend_up' : 'admin/health.detail.overview.trend_down', abs($points) === 1.0 ? 1 : 2, [
                'points' => (string) Number::format(abs($points), maxPrecision: 1, locale: App::getLocale()),
            ]),
            'tone' => $points > 0 ? 'success' : 'danger',
        ];
    }

    /**
     * @param  array<string, int>  $statusCounts
     */
    private function failedRuns(array $statusCounts): int
    {
        return ($statusCounts[HealthCheckStatus::Failed->value] ?? 0) + ($statusCounts[HealthCheckStatus::Crashed->value] ?? 0);
    }

    /**
     * @param  AvailabilityDay  $day
     * @return DayMark
     */
    private function dayMark(array $day, string $dateFormat): array
    {
        $statusCounts = $day['statusCounts'];
        $failedRuns = $this->failedRuns($statusCounts);
        $warnedRuns = $statusCounts[HealthCheckStatus::Warning->value] ?? 0;
        $healthyRuns = $statusCounts[HealthCheckStatus::Ok->value] ?? 0;
        $healthCheckStatus = match (true) {
            $day['percentage'] === null => ($statusCounts[HealthCheckStatus::Skipped->value] ?? 0) > 0 ? HealthCheckStatus::Skipped : HealthCheckStatus::NoData,
            $failedRuns > 0 => HealthCheckStatus::Failed,
            $warnedRuns > 0 => HealthCheckStatus::Warning,
            default => HealthCheckStatus::Ok,
        };

        $details = $day['percentage'] === null ? [] : [TranslatedText::of('admin/health.detail.availability.day_percentage', [
            'percentage' => (string) Number::format($day['percentage'], maxPrecision: 1, locale: App::getLocale()),
        ])];

        if ($healthyRuns > 0) {
            $details[] = trans_choice('admin/health.detail.availability.day_healthy_runs', $healthyRuns, ['count' => $healthyRuns]);
        }

        if ($failedRuns > 0) {
            $details[] = trans_choice('admin/health.detail.availability.day_failures', $failedRuns, ['count' => $failedRuns]);
        }

        if ($warnedRuns > 0) {
            $details[] = trans_choice('admin/health.detail.availability.day_warnings', $warnedRuns, ['count' => $warnedRuns]);
        }

        return [
            'date' => $day['date']->translatedFormat($dateFormat),
            'result' => ['label' => $healthCheckStatus->label(), 'icon' => $healthCheckStatus->icon(), 'tone' => $healthCheckStatus->tone()],
            'details' => $details,
        ];
    }

    /**
     * @param  FigureNote|null  $note
     * @return UptimeFigure
     */
    private function uptimeFigure(string $key, ?float $uptimePercentage, ?array $note): array
    {
        $label = TranslatedText::of("admin/health.detail.overview.{$key}");

        if ($uptimePercentage === null) {
            return [
                'label' => $label,
                'value' => TranslatedText::of('admin/scheduled-tasks.detail.statistics.empty'),
                'footer' => ['text' => TranslatedText::of('admin/health.detail.overview.no_runs'), 'tone' => 'gray', 'icon' => Heroicon::OutlinedMinusCircle],
                'note' => null,
            ];
        }

        $formattedPercentage = Number::percentage($uptimePercentage, maxPrecision: 1, locale: App::getLocale());
        $tone = match (true) {
            $uptimePercentage >= self::HEALTHY_UPTIME => 'success',
            $uptimePercentage >= self::WARNING_UPTIME => 'warning',
            default => 'danger',
        };

        return [
            'label' => $label,
            'value' => \is_string($formattedPercentage) ? $formattedPercentage : $uptimePercentage.'%',
            'footer' => [
                'text' => TranslatedText::of($uptimePercentage >= 100.0
                    ? 'admin/health.detail.overview.all_runs_ok'
                    : 'admin/health.detail.overview.some_runs_failed'),
                'tone' => $tone,
                'icon' => $tone === 'success' ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedExclamationTriangle,
            ],
            'note' => $note,
        ];
    }
}
