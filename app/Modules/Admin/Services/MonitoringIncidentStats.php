<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringIncident;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The figures of the incidents inbox: what is waiting now, how long the team took to take and to resolve the incidents
 * of the last days, and which targets keep opening incidents. Each figure is one aggregate query.
 *
 * @phpstan-type ResponseTime array{averageSeconds: int|null, count: int}
 * @phpstan-type IncidentsSummary array{unresolved: int, critical: int, timeToAcknowledge: ResponseTime, timeToResolve: ResponseTime}
 */
final readonly class MonitoringIncidentStats
{
    /**
     * The days whose taken and resolved incidents make the average response times.
     */
    public const int AVERAGE_WINDOW_DAYS = 30;

    /**
     * The days in which a target that opens REPEAT_THRESHOLD incidents or more counts as repeating.
     */
    public const int REPEAT_WINDOW_DAYS = 7;

    public const int REPEAT_THRESHOLD = 3;

    /**
     * The unresolved incidents, how many of them are critical, and the average time from the start of the problem
     * until someone took it and until it was resolved, by hand or on its own. An average without incidents is null,
     * not zero.
     *
     * @return IncidentsSummary
     */
    public function summary(): array
    {
        $unresolved = MonitoringIncident::query()
            ->where('status', '!=', MonitoringIncidentStatus::Resolved)
            ->selectRaw('COUNT(*) as unresolved_count, COALESCE(SUM(severity = ?), 0) as critical_count', [MonitoringSeverity::Critical->value])
            ->toBase()
            ->first();

        $since = CarbonImmutable::now()->subDays(self::AVERAGE_WINDOW_DAYS);
        $responseTimes = MonitoringIncident::query()
            ->where(static function (Builder $builder) use ($since): void {
                $builder->where('acknowledged_at', '>=', $since)->orWhere('resolved_at', '>=', $since);
            })
            ->selectRaw(
                'AVG(CASE WHEN acknowledged_at >= ? THEN TIMESTAMPDIFF(SECOND, opened_at, acknowledged_at) END) as acknowledge_average, '
                .'COALESCE(SUM(acknowledged_at >= ?), 0) as acknowledge_count, '
                .'AVG(CASE WHEN resolved_at >= ? THEN TIMESTAMPDIFF(SECOND, opened_at, resolved_at) END) as resolve_average, '
                .'COALESCE(SUM(resolved_at >= ?), 0) as resolve_count',
                [$since, $since, $since, $since],
            )
            ->toBase()
            ->first();

        return [
            'unresolved' => $this->integer($unresolved->unresolved_count ?? 0),
            'critical' => $this->integer($unresolved->critical_count ?? 0),
            'timeToAcknowledge' => $this->responseTime($responseTimes->acknowledge_average ?? null, $responseTimes->acknowledge_count ?? 0),
            'timeToResolve' => $this->responseTime($responseTimes->resolve_average ?? null, $responseTimes->resolve_count ?? 0),
        ];
    }

    /**
     * How many incidents each target opened in the last REPEAT_WINDOW_DAYS days, by target type and target key, only
     * for the targets that reached REPEAT_THRESHOLD.
     *
     * @return array<value-of<MonitoringTargetType>, array<string, int>>
     */
    public function repeatCounts(): array
    {
        $rows = MonitoringIncident::query()
            ->where('opened_at', '>=', CarbonImmutable::now()->subDays(self::REPEAT_WINDOW_DAYS))
            ->groupBy('target_type', 'target_key')
            ->havingRaw('COUNT(*) >= ?', [self::REPEAT_THRESHOLD])
            ->selectRaw('target_type, target_key, COUNT(*) as incident_count')
            ->toBase()
            ->get();

        $counts = [];

        foreach ($rows as $row) {
            $monitoringTargetType = MonitoringTargetType::tryFrom($this->string($row->target_type ?? null));

            if ($monitoringTargetType instanceof MonitoringTargetType) {
                $counts[$monitoringTargetType->value][$this->string($row->target_key ?? null)] = $this->integer($row->incident_count ?? 0);
            }
        }

        return $counts;
    }

    /**
     * @return ResponseTime
     */
    private function responseTime(mixed $averageSeconds, mixed $count): array
    {
        $incidentCount = $this->integer($count);

        return [
            'averageSeconds' => $incidentCount === 0 || ! is_numeric($averageSeconds) ? null : (int) round((float) $averageSeconds),
            'count' => $incidentCount,
        ];
    }

    private function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function string(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
