<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\HealthCheckMeasurementData;
use App\Modules\Admin\Data\HealthCheckResultData;
use App\Modules\Admin\Enums\HealthCheckStatus;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringIncident;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResults;
use stdClass;

/**
 * The figures of the Health page's summary: the oldest problem among the checks that need attention, the share of OK
 * runs of all the checks over 24 hours (with one value per hour) and 7 days, the measurement of the run closest to its
 * failure limit and the unresolved incidents of the checks, with the oldest one and when the last one was resolved. It reads the stored run and history and runs no check.
 * Like `HealthCheckHistory::uptimePercentage()`, skipped runs do not count.
 *
 * @phpstan-type OldestProblem array{checkName: string, label: string, status: HealthCheckStatus, since: CarbonImmutable}
 * @phpstan-type ClosestMeasurement array{checkName: string, measurement: HealthCheckMeasurementData, failureShare: float}
 * @phpstan-type OpenIncidents array{count: int, labels: list<string>, oldest: MonitoringIncident|null, acknowledgedCount: int, lastResolvedAt: CarbonImmutable|null}
 * @phpstan-type BoardSummary array{
 *     oldestProblem: OldestProblem|null,
 *     uptime: array{last24Hours: float|null, last7Days: float|null, hourly: list<float|null>},
 *     closestMeasurement: ClosestMeasurement|null,
 *     openIncidents: OpenIncidents,
 * }
 */
final readonly class HealthBoardSummary
{
    /**
     * How many hours the hourly uptime covers, the current one included.
     */
    public const int HOURS = 24;

    private const int WEEK_DAYS = 7;

    public function __construct(
        private HealthCheckHistory $healthCheckHistory,
        private HealthCheckMeasurements $healthCheckMeasurements,
    ) {}

    /**
     * The summary of the given run, whose checks that need attention the Health board already picked.
     *
     * @param  list<HealthCheckResultData>  $checksNeedingAttention
     * @return BoardSummary
     */
    public function forRun(?StoredCheckResults $storedCheckResults, array $checksNeedingAttention): array
    {
        return [
            'oldestProblem' => $this->oldestProblem($checksNeedingAttention),
            'uptime' => $this->uptime(),
            'closestMeasurement' => $this->closestMeasurement($storedCheckResults),
            'openIncidents' => $this->openIncidents(),
        ];
    }

    /**
     * The check that has been in its problem the longest, with since when, or null when none needs attention.
     *
     * @param  list<HealthCheckResultData>  $checksNeedingAttention
     * @return OldestProblem|null
     */
    private function oldestProblem(array $checksNeedingAttention): ?array
    {
        $oldestProblem = null;

        foreach ($checksNeedingAttention as $checkNeedingAttention) {
            $since = $this->healthCheckHistory->statusSince($checkNeedingAttention->name);

            if ($since instanceof CarbonImmutable && ($oldestProblem === null || $since->lt($oldestProblem['since']))) {
                $oldestProblem = [
                    'checkName' => $checkNeedingAttention->name,
                    'label' => $checkNeedingAttention->label,
                    'status' => $checkNeedingAttention->status,
                    'since' => $since,
                ];
            }
        }

        return $oldestProblem;
    }

    /**
     * The share of OK runs of all the checks over the last 24 hours, hour by hour from the oldest, and 7 days. The
     * dashboard's system health block reads it alone, without the rest of the summary.
     *
     * @return array{last24Hours: float|null, last7Days: float|null, hourly: list<float|null>}
     */
    public function uptime(): array
    {
        $firstHour = CarbonImmutable::now()->startOfHour()->subHours(self::HOURS - 1);
        $countsByHour = [];

        /** @var Collection<int, object{day: string, hour: int|string, status: string, runs: int|string}&stdClass> $rows */
        $rows = HealthCheckResultHistoryItem::query()
            ->where('created_at', '>=', $firstHour)
            ->toBase()
            ->selectRaw('DATE(created_at) as day, HOUR(created_at) as hour, status, COUNT(*) as runs')
            ->groupByRaw('DATE(created_at), HOUR(created_at), status')
            ->get();

        foreach ($rows as $row) {
            $countsByHour[\sprintf('%s %02d', $row->day, (int) $row->hour)][$row->status] = (int) $row->runs;
        }

        $hourly = [];

        for ($hourIndex = 0; $hourIndex < self::HOURS; $hourIndex++) {
            $hourly[] = $this->okShare($countsByHour[$firstHour->addHours($hourIndex)->format('Y-m-d H')] ?? []);
        }

        /** @var array<string, int|string> $weekCounts */
        $weekCounts = HealthCheckResultHistoryItem::query()
            ->where('created_at', '>=', CarbonImmutable::now()->subDays(self::WEEK_DAYS))
            ->toBase()
            ->selectRaw('status, COUNT(*) as runs')
            ->groupBy('status')
            ->pluck('runs', 'status')
            ->all();

        return [
            'last24Hours' => $this->okShare(...array_values($countsByHour)),
            'last7Days' => $this->okShare(array_map(intval(...), $weekCounts)),
            'hourly' => $hourly,
        ];
    }

    /**
     * The share of OK runs in the given counts of runs per status, from 0 to 100 with one decimal, or null when no run
     * counts.
     *
     * @param  array<string, int>  ...$statusCounts
     */
    private function okShare(array ...$statusCounts): ?float
    {
        $runs = 0;
        $okRuns = 0;

        foreach ($statusCounts as $statusCount) {
            $runs += array_sum($statusCount) - ($statusCount[HealthCheckStatus::Skipped->value] ?? 0);
            $okRuns += $statusCount[HealthCheckStatus::Ok->value] ?? 0;
        }

        return $runs === 0 ? null : round($okRuns / $runs * 100, 1);
    }

    /**
     * The measurement of the run with the highest share of its failure limit, or null when no measurement has one.
     *
     * @return ClosestMeasurement|null
     */
    private function closestMeasurement(?StoredCheckResults $storedCheckResults): ?array
    {
        $closestMeasurement = null;

        foreach ($storedCheckResults->storedCheckResults ?? [] as $storedCheckResult) {
            foreach ($this->healthCheckMeasurements->forResult($storedCheckResult->name, $storedCheckResult->meta) as $healthCheckMeasurementData) {
                $failureAt = $healthCheckMeasurementData->failureAt;

                if ($failureAt === null || $failureAt <= 0.0) {
                    continue;
                }

                $failureShare = $healthCheckMeasurementData->value / $failureAt;

                if ($closestMeasurement === null || $failureShare > $closestMeasurement['failureShare']) {
                    $closestMeasurement = [
                        'checkName' => $storedCheckResult->name,
                        'measurement' => $healthCheckMeasurementData,
                        'failureShare' => $failureShare,
                    ];
                }
            }
        }

        return $closestMeasurement;
    }

    /**
     * How many incidents of the health checks nobody resolved yet, the names of their checks, the oldest one, how
     * many an administrator acknowledged and when the last resolved one was resolved.
     *
     * @return OpenIncidents
     */
    private function openIncidents(): array
    {
        $incidents = MonitoringIncident::query()
            ->unresolved()
            ->where('target_type', MonitoringTargetType::HealthCheck)
            ->oldest('opened_at')
            ->orderBy('id')
            ->get();

        $lastResolvedIncident = MonitoringIncident::query()
            ->where('target_type', MonitoringTargetType::HealthCheck)
            ->whereNotNull('resolved_at')
            ->latest('resolved_at')
            ->first(['id', 'resolved_at']);

        return [
            'count' => $incidents->count(),
            'labels' => array_values(array_unique($incidents->map(static fn (MonitoringIncident $monitoringIncident): string => $monitoringIncident->targetLabel())->all())),
            'oldest' => $incidents->first(),
            'acknowledgedCount' => $incidents->filter(static fn (MonitoringIncident $monitoringIncident): bool => $monitoringIncident->acknowledged_at !== null)->count(),
            'lastResolvedAt' => $lastResolvedIncident?->resolved_at,
        ];
    }
}
