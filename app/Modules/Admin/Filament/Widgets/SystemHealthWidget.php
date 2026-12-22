<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Widgets;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\FillsDashboardRows;
use App\Modules\Admin\Filament\Concerns\FormatsLocalizedNumbers;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Services\HealthBoardSummary;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Override;
use Spatie\Health\ResultStores\ResultStore;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;

/**
 * The state of the system on the dashboard, in the words of the Health page: the overall status of the latest stored
 * run of `health:check` and when it finished, the uptime of the last 24 hours and 7 days, and one bar per hour of the
 * last 24, with links to the Health and Scheduled tasks pages. It does not count the checks by status: the needs
 * attention block does. Only administrators who may view the monitoring see it.
 *
 * @phpstan-type UptimeBar array{height: int, tone: 'success'|'warning'|'danger'|'gray', label: string}
 */
class SystemHealthWidget extends Widget
{
    use FillsDashboardRows;
    use FormatsLocalizedNumbers;

    public const string STATUS_OK = 'ok';

    public const string STATUS_WARNING = 'warning';

    public const string STATUS_FAILED = 'failed';

    /**
     * The stored check statuses counted as failed. `crashed` is a check that threw, so it fails like `failed`;
     * `skipped` checks are not counted.
     *
     * @var list<string>
     */
    private const array FAILING_STATUSES = ['failed', 'crashed'];

    /**
     * The uptime from which an hour is amber instead of red.
     */
    private const float WARNING_UPTIME = 90.0;

    /**
     * The height, in percent, of the bar of an hour without runs or with a very low uptime, so that it still shows.
     */
    private const int EMPTY_BAR_HEIGHT = 12;

    #[Override]
    protected string $view = 'admin::filament.widgets.system-health';

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The counts of the latest stored health check run, or null when no run was stored yet.
     *
     * @return array{ok: int, warning: int, failed: int, overall: 'ok'|'warning'|'failed', checkedAt: CarbonImmutable}|null
     */
    public function getHealthChecks(): ?array
    {
        return self::latestHealthCheckCounts();
    }

    /**
     * The counts of the latest stored health check run by status, or null when no run was stored yet. The dashboard's
     * needs attention section reads the same counts.
     *
     * @return array{ok: int, warning: int, failed: int, overall: 'ok'|'warning'|'failed', checkedAt: CarbonImmutable}|null
     */
    public static function latestHealthCheckCounts(): ?array
    {
        $latestResults = resolve(ResultStore::class)->latestResults();

        if ($latestResults === null || $latestResults->storedCheckResults->isEmpty()) {
            return null;
        }

        $statuses = $latestResults->storedCheckResults
            ->map(static fn (StoredCheckResult $storedCheckResult): string => $storedCheckResult->status);

        $failedCount = $statuses->filter(static fn (string $status): bool => \in_array($status, self::FAILING_STATUSES, true))->count();
        $warningCount = $statuses->filter(static fn (string $status): bool => $status === self::STATUS_WARNING)->count();

        return [
            'ok' => $statuses->filter(static fn (string $status): bool => $status === self::STATUS_OK)->count(),
            'warning' => $warningCount,
            'failed' => $failedCount,
            'overall' => match (true) {
                $failedCount > 0 => self::STATUS_FAILED,
                $warningCount > 0 => self::STATUS_WARNING,
                default => self::STATUS_OK,
            },
            'checkedAt' => CarbonImmutable::instance($latestResults->finishedAt),
        ];
    }

    /**
     * The uptime of the last 24 hours and of 7 days as text, null without runs, and one bar per hour of the last 24
     * from the oldest: its height follows its uptime, its tone is green at 100 %, amber from 90 % and red below, and
     * gray for an hour without runs.
     *
     * @return array{last24Hours: string|null, last7Days: string|null, bars: list<UptimeBar>}
     */
    public function getUptime(): array
    {
        $uptime = resolve(HealthBoardSummary::class)->uptime();
        $firstHour = CarbonImmutable::now()->startOfHour()->subHours(HealthBoardSummary::HOURS - 1);
        $bars = [];

        foreach ($uptime['hourly'] as $hourIndex => $percentage) {
            $hour = $firstHour->addHours($hourIndex)->format('H:00');

            $bars[] = $percentage === null ? [
                'height' => self::EMPTY_BAR_HEIGHT,
                'tone' => 'gray',
                'label' => TranslatedText::of('admin/dashboard.system_health.hour_no_runs', ['hour' => $hour]),
            ] : [
                'height' => max(self::EMPTY_BAR_HEIGHT, (int) round($percentage)),
                'tone' => match (true) {
                    $percentage >= 100.0 => 'success',
                    $percentage >= self::WARNING_UPTIME => 'warning',
                    default => 'danger',
                },
                'label' => TranslatedText::of('admin/dashboard.system_health.hour', [
                    'hour' => $hour,
                    'percentage' => self::formattedNumber($percentage, 1),
                ]),
            ];
        }

        return [
            'last24Hours' => $uptime['last24Hours'] === null ? null : TranslatedText::of('admin/dashboard.system_health.uptime_value', [
                'percentage' => self::formattedNumber($uptime['last24Hours'], 1),
            ]),
            'last7Days' => $uptime['last7Days'] === null ? null : TranslatedText::of('admin/dashboard.system_health.uptime_week', [
                'percentage' => self::formattedNumber($uptime['last7Days'], 1),
            ]),
            'bars' => $bars,
        ];
    }

    public function getHealthUrl(): string
    {
        return HealthCheckResults::getUrl(panel: 'admin');
    }

    public function getScheduledTasksUrl(): string
    {
        return ScheduledTasks::getUrl(panel: 'admin');
    }
}
