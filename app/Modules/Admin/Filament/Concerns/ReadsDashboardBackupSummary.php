<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Concerns;

use App\Modules\Admin\Data\BackupListingData;
use App\Modules\Admin\Data\DashboardBackupSummaryData;
use App\Modules\Admin\Services\BackupManagementService;
use App\Modules\Admin\Services\DashboardBackupSummaryCache;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Reads the backup summary that the dashboard widgets show: aggregate counts without archive filenames, cached for
 * `DashboardBackupSummaryCache::TTL_MINUTES` minutes. It does not catch the errors of the backup storage: the widget
 * that calls it decides what to show instead.
 */
trait ReadsDashboardBackupSummary
{
    /**
     * After how many hours the latest backup counts as a problem.
     */
    public const int STALE_BACKUP_HOURS = 48;

    protected function backupSummary(User $authenticatedUser): DashboardBackupSummaryData
    {
        return Cache::remember(
            DashboardBackupSummaryCache::KEY,
            now()->addMinutes(DashboardBackupSummaryCache::TTL_MINUTES),
            fn (): DashboardBackupSummaryData => $this->summarizeBackups(
                resolve(BackupManagementService::class)->listBackups($authenticatedUser),
            ),
        );
    }

    /**
     * How long ago the latest available backup was made, or "Unavailable" without one.
     */
    protected function formatLatestBackupAge(DashboardBackupSummaryData $dashboardBackupSummaryData): string
    {
        return $dashboardBackupSummaryData->latestCreatedAt === null
            ? TranslatedText::of('admin/common.unavailable')
            : CarbonImmutable::parse($dashboardBackupSummaryData->latestCreatedAt)->diffForHumans();
    }

    /**
     * How many backups are available and whether the destination is healthy.
     */
    protected function formatBackupDescription(DashboardBackupSummaryData $dashboardBackupSummaryData): string
    {
        $availability = $dashboardBackupSummaryData->totalCount === 0
            ? TranslatedText::of('admin/dashboard.backup_summary.none_found')
            : trans_choice('admin/dashboard.backup_summary.available', $dashboardBackupSummaryData->availableCount, [
                'available' => $dashboardBackupSummaryData->availableCount,
                'total' => $dashboardBackupSummaryData->totalCount,
            ]);

        $destinationHealth = TranslatedText::of($dashboardBackupSummaryData->healthy
            ? 'admin/dashboard.backup_summary.destination_healthy'
            : 'admin/dashboard.backup_summary.destination_needs_attention');

        return "{$availability} · {$destinationHealth}";
    }

    protected function backupSummaryColor(DashboardBackupSummaryData $dashboardBackupSummaryData): string
    {
        return $dashboardBackupSummaryData->healthy
            && $dashboardBackupSummaryData->availableCount === $dashboardBackupSummaryData->totalCount
            && $dashboardBackupSummaryData->totalCount > 0
                ? 'success'
                : 'warning';
    }

    /**
     * The texts of what is wrong with the backups: an unhealthy destination, no backups, backups that are not
     * available, or a latest backup older than `STALE_BACKUP_HOURS` hours. Empty when nothing is wrong.
     *
     * @return list<string>
     */
    protected function backupProblems(DashboardBackupSummaryData $dashboardBackupSummaryData): array
    {
        $problems = [];

        if (! $dashboardBackupSummaryData->healthy) {
            $problems[] = TranslatedText::of('admin/dashboard.backup_summary.problems.destination');
        }

        if ($dashboardBackupSummaryData->totalCount === 0) {
            $problems[] = TranslatedText::of('admin/dashboard.backup_summary.problems.none');

            return $problems;
        }

        $unavailableCount = $dashboardBackupSummaryData->totalCount - $dashboardBackupSummaryData->availableCount;

        if ($unavailableCount > 0) {
            $problems[] = trans_choice('admin/dashboard.backup_summary.problems.unavailable_backups', $unavailableCount);
        }

        if (
            $dashboardBackupSummaryData->latestCreatedAt !== null
            && CarbonImmutable::parse($dashboardBackupSummaryData->latestCreatedAt)
                ->lessThan(CarbonImmutable::now()->subHours(self::STALE_BACKUP_HOURS))
        ) {
            $problems[] = TranslatedText::of('admin/dashboard.backup_summary.problems.stale', [
                'hours' => self::STALE_BACKUP_HOURS,
            ]);
        }

        return $problems;
    }

    /**
     * The counts of the listing and the date of its latest available backup, without filenames.
     */
    private function summarizeBackups(BackupListingData $backupListingData): DashboardBackupSummaryData
    {
        $availableCount = 0;
        $latestBackupTimestamp = null;
        $latestBackupCreatedAt = null;

        foreach ($backupListingData->backups as $backup) {
            if (! $backup['available']) {
                continue;
            }

            $availableCount++;

            if ($backup['created_at'] === null) {
                continue;
            }

            $createdAt = CarbonImmutable::parse($backup['created_at']);

            if (! $latestBackupTimestamp instanceof CarbonImmutable || $createdAt->greaterThan($latestBackupTimestamp)) {
                $latestBackupTimestamp = $createdAt;
                $latestBackupCreatedAt = $createdAt->toIso8601String();
            }
        }

        return new DashboardBackupSummaryData(
            availableCount: $availableCount,
            totalCount: \count($backupListingData->backups),
            latestCreatedAt: $latestBackupCreatedAt,
            healthy: $backupListingData->health['healthy'],
        );
    }
}
