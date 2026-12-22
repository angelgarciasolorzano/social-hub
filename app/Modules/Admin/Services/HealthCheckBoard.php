<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\HealthCheckResultData;
use App\Modules\Admin\Enums\HealthCheckArea;
use App\Modules\Admin\Enums\HealthCheckStatus;
use Illuminate\Support\Collection;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResults;

/**
 * Orders the results of one run of the health checks for the Health page: the ones that need attention first, from the
 * most to the least serious, and the others by area. Every check is in one of the two, never in both. It only reads
 * the run it receives, so it makes no query.
 *
 * @phpstan-type HealthBoard array{
 *     overallStatus: HealthCheckStatus,
 *     statusCounts: array<string, int>,
 *     needsAttention: list<HealthCheckResultData>,
 *     areas: list<array{area: HealthCheckArea, checks: list<HealthCheckResultData>}>,
 * }
 */
final readonly class HealthCheckBoard
{
    public function __construct(private HealthCheckTexts $healthCheckTexts) {}

    /**
     * The board of a run, or an empty one with the `NoData` status when there is no run. The status counts hold every
     * status, the most serious first and with its zeros, and an area without checks to show is left out.
     *
     * @return HealthBoard
     */
    public function forRun(?StoredCheckResults $storedCheckResults): array
    {
        $checks = $this->orderedChecks($storedCheckResults);
        $needsAttention = $checks->filter(static fn (HealthCheckResultData $healthCheckResultData): bool => $healthCheckResultData->status->needsAttention());
        $otherChecks = $checks->reject(static fn (HealthCheckResultData $healthCheckResultData): bool => $healthCheckResultData->status->needsAttention());

        $areas = [];

        foreach (HealthCheckArea::cases() as $healthCheckArea) {
            $areaChecks = $otherChecks->where('area', $healthCheckArea);

            if ($areaChecks->isNotEmpty()) {
                $areas[] = ['area' => $healthCheckArea, 'checks' => array_values($areaChecks->all())];
            }
        }

        return [
            'overallStatus' => $this->overallStatus($checks),
            'statusCounts' => $this->statusCounts($checks),
            'needsAttention' => array_values($needsAttention->sortByDesc(
                static fn (HealthCheckResultData $healthCheckResultData): int => $healthCheckResultData->status->severity(),
            )->all()),
            'areas' => $areas,
        ];
    }

    /**
     * The checks of the run in the order of their areas, the ones no area names at the end.
     *
     * @return Collection<int, HealthCheckResultData>
     */
    private function orderedChecks(?StoredCheckResults $storedCheckResults): Collection
    {
        if (! $storedCheckResults instanceof StoredCheckResults) {
            return new Collection;
        }

        $positions = array_flip(array_merge(...array_map(
            static fn (HealthCheckArea $healthCheckArea): array => $healthCheckArea->checkNames(),
            HealthCheckArea::cases(),
        )));

        return $storedCheckResults->storedCheckResults
            ->map(fn (StoredCheckResult $storedCheckResult): HealthCheckResultData => new HealthCheckResultData(
                name: $storedCheckResult->name,
                label: $this->healthCheckTexts->label($storedCheckResult->name, $storedCheckResult->label),
                status: HealthCheckStatus::fromStored($storedCheckResult->status),
                area: HealthCheckArea::forCheck($storedCheckResult->name),
                summary: $this->healthCheckTexts->summary($storedCheckResult->shortSummary),
                message: $this->healthCheckTexts->message($storedCheckResult->notificationMessage ?? ''),
            ))
            ->sortBy(static fn (HealthCheckResultData $healthCheckResultData): int => $positions[$healthCheckResultData->name] ?? PHP_INT_MAX)
            ->values();
    }

    /**
     * The most serious status of the checks. A skipped check does not change it, unless every one was skipped.
     *
     * @param  Collection<int, HealthCheckResultData>  $checks
     */
    private function overallStatus(Collection $checks): HealthCheckStatus
    {
        $statuses = $checks->map(static fn (HealthCheckResultData $healthCheckResultData): HealthCheckStatus => $healthCheckResultData->status);
        $ranStatuses = $statuses->reject(static fn (HealthCheckStatus $healthCheckStatus): bool => $healthCheckStatus === HealthCheckStatus::Skipped);

        return ($ranStatuses->isEmpty() ? $statuses : $ranStatuses)
            ->sortByDesc(static fn (HealthCheckStatus $healthCheckStatus): int => $healthCheckStatus->severity())
            ->first() ?? HealthCheckStatus::NoData;
    }

    /**
     * How many checks are in each status, keyed by its value.
     *
     * @param  Collection<int, HealthCheckResultData>  $checks
     * @return array<string, int>
     */
    private function statusCounts(Collection $checks): array
    {
        $statuses = HealthCheckStatus::cases();
        usort($statuses, static fn (HealthCheckStatus $first, HealthCheckStatus $second): int => $second->severity() <=> $first->severity());

        $statusCounts = [];

        foreach ($statuses as $status) {
            $statusCounts[$status->value] = $checks->where('status', $status)->count();
        }

        return $statusCounts;
    }
}
