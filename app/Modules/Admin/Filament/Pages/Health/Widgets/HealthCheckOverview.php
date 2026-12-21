<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Health\Widgets;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\HealthCheckStatus;
use App\Modules\Admin\Services\HealthCheckAvailability;
use App\Modules\Admin\Services\HealthCheckHistory;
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

/**
 * The uptime of one health check's detail page: the share of OK runs over the last 24 hours and 7 days, and one mark
 * per day of the last 30 days with its share and its failed and warned runs. A day without runs that count shows as
 * 'No data', never as a failure, and a period without them shows '—'. The check's name is locked.
 *
 * @phpstan-import-type AvailabilityDay from HealthCheckAvailability
 *
 * @phpstan-type UptimeFigure array{label: string, value: string, footer: array{text: string, tone: 'success'|'danger'|'warning'|'gray', icon: Heroicon}}
 * @phpstan-type DayMark array{date: string, result: array{label: string, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'}, details: list<string>}
 */
class HealthCheckOverview extends Widget
{
    /**
     * The days the strip shows, today included.
     */
    public const int STRIP_DAYS = 30;

    /**
     * The uptime, in percent, from which a figure shows as healthy; below `WARNING_UPTIME` it shows as failing.
     */
    private const float HEALTHY_UPTIME = 99.0;

    private const float WARNING_UPTIME = 95.0;

    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected string $view = 'admin::filament.health.health-check-overview';

    #[Locked]
    public string $checkName;

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The uptime of the last 24 hours and of the last 7 days, in that order.
     *
     * @return list<UptimeFigure>
     */
    public function uptimeFigures(): array
    {
        $healthCheckHistory = resolve(HealthCheckHistory::class);

        return [
            $this->uptimeFigure('uptime_24_hours', $healthCheckHistory->uptimePercentage($this->checkName, 24)),
            $this->uptimeFigure('uptime_7_days', $healthCheckHistory->uptimePercentage($this->checkName, 7 * 24)),
        ];
    }

    /**
     * One mark per day of the last `STRIP_DAYS` days, the oldest first, in the shape the run strip expects.
     *
     * @return list<DayMark>
     */
    public function dayMarks(): array
    {
        $today = CarbonImmutable::today();
        $dateFormat = TranslatedText::of('admin/monitoring.digest.date_format');

        return array_map(
            fn (array $day): array => $this->dayMark($day, $dateFormat),
            resolve(HealthCheckAvailability::class)->days($this->checkName, $today->subDays(self::STRIP_DAYS - 1), $today),
        );
    }

    /**
     * @param  AvailabilityDay  $day
     * @return DayMark
     */
    private function dayMark(array $day, string $dateFormat): array
    {
        $statusCounts = $day['statusCounts'];
        $failedRuns = ($statusCounts[HealthCheckStatus::Failed->value] ?? 0) + ($statusCounts[HealthCheckStatus::Crashed->value] ?? 0);
        $warnedRuns = $statusCounts[HealthCheckStatus::Warning->value] ?? 0;
        $healthCheckStatus = match (true) {
            $day['percentage'] === null => ($statusCounts[HealthCheckStatus::Skipped->value] ?? 0) > 0 ? HealthCheckStatus::Skipped : HealthCheckStatus::NoData,
            $failedRuns > 0 => HealthCheckStatus::Failed,
            $warnedRuns > 0 => HealthCheckStatus::Warning,
            default => HealthCheckStatus::Ok,
        };

        $details = $day['percentage'] === null ? [] : [TranslatedText::of('admin/health.detail.availability.day_percentage', [
            'percentage' => (string) Number::format($day['percentage'], maxPrecision: 1, locale: App::getLocale()),
        ])];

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
     * @return UptimeFigure
     */
    private function uptimeFigure(string $key, ?float $uptimePercentage): array
    {
        $label = TranslatedText::of("admin/health.detail.overview.{$key}");

        if ($uptimePercentage === null) {
            return [
                'label' => $label,
                'value' => TranslatedText::of('admin/scheduled-tasks.detail.statistics.empty'),
                'footer' => ['text' => TranslatedText::of('admin/health.detail.overview.no_runs'), 'tone' => 'gray', 'icon' => Heroicon::OutlinedMinusCircle],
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
        ];
    }
}
