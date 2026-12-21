<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Health;

use App\Modules\Admin\Enums\HealthCheckStatus;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Services\HealthCheckBoard;
use App\Modules\Admin\Services\HealthCheckTexts;
use App\Modules\Admin\Services\MonitoringNavigationCounts;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Override;
use ShuvroRoy\FilamentSpatieLaravelHealth\Pages\HealthCheckResults as PluginHealthCheckResults;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResults;

/**
 * The Health page of the laravel-health plugin, in the panel's language. `health:check` stores the checks'
 * labels, summaries and messages in English, so `HealthCheckTexts` translates them when shown. Its own view is a
 * status board (`HealthCheckBoard`): the checks that need attention first, then the others by area.
 */
class HealthCheckResults extends PluginHealthCheckResults
{
    /**
     * The checks run every minute, so a latest run older than this means they stopped running.
     */
    private const int STALE_AFTER_MINUTES = 5;

    #[Override]
    protected string $view = 'admin::filament.health.health-check-results';

    /**
     * How many checks failed in the latest run, or nothing when none did.
     */
    #[Override]
    public static function getNavigationBadge(): ?string
    {
        $count = resolve(MonitoringNavigationCounts::class)->failingHealthChecks();

        return $count === null ? null : (string) $count;
    }

    #[Override]
    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    #[Override]
    public static function getNavigationBadgeTooltip(): ?string
    {
        $count = resolve(MonitoringNavigationCounts::class)->failingHealthChecks();

        return $count === null ? null : trans_choice('admin/monitoring.navigation_badges.health', $count);
    }

    /**
     * The board of the latest run, or of the saved run in `?run=`, ready to print. `hasUnavailableRun` is a saved run
     * that no longer exists; `isStale` is a latest run too old for checks that run every minute.
     *
     * @return array<string, mixed>
     */
    #[Override]
    protected function getViewData(): array
    {
        $checkResults = parent::getViewData()['checkResults'] ?? null;
        $storedCheckResults = $checkResults instanceof StoredCheckResults ? $checkResults : null;
        $lastRanAt = $storedCheckResults instanceof StoredCheckResults ? CarbonImmutable::instance($storedCheckResults->finishedAt) : null;
        $board = resolve(HealthCheckBoard::class)->forRun($storedCheckResults);
        $isSavedRun = $this->run !== null;

        return [
            'headline' => $this->headline($board['overallStatus'], \count($board['needsAttention'])),
            'overallStatus' => $board['overallStatus'],
            'statuses' => $this->statusSummary($board['statusCounts']),
            'checksWithProblems' => $board['needsAttention'],
            'areas' => $board['areas'],
            'detailUrls' => $isSavedRun ? [] : $this->detailUrls($storedCheckResults),
            'scheduledTasksUrl' => ! $isSavedRun && ScheduledTasks::canAccess() ? ScheduledTasks::getUrl() : null,
            'lastRanAt' => $lastRanAt,
            'isSavedRun' => $isSavedRun,
            'isStale' => ! $isSavedRun && $lastRanAt?->lt(now()->subMinutes(self::STALE_AFTER_MINUTES)) === true,
            'hasUnavailableRun' => $isSavedRun && ! $storedCheckResults instanceof StoredCheckResults,
        ];
    }

    /**
     * How the whole run went in one sentence: how many checks need attention, that all is well, or the status itself
     * when there is nothing to celebrate, such as a run whose checks were all skipped.
     */
    private function headline(HealthCheckStatus $healthCheckStatus, int $needsAttentionCount): string
    {
        return match (true) {
            $needsAttentionCount > 0 => trans_choice('admin/health.board.problems', $needsAttentionCount),
            $healthCheckStatus === HealthCheckStatus::Ok => TranslatedText::of('admin/health.board.all_healthy'),
            default => $healthCheckStatus->label(),
        };
    }

    /**
     * The status counts as the shared `status-summary` component takes them.
     *
     * @param  array<string, int>  $statusCounts
     * @return list<array{key: string, label: string, count: int, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'}>
     */
    private function statusSummary(array $statusCounts): array
    {
        $statuses = [];

        foreach ($statusCounts as $storedStatus => $count) {
            $healthCheckStatus = HealthCheckStatus::fromStored($storedStatus);
            $statuses[] = [
                'key' => $storedStatus,
                'label' => $healthCheckStatus->label(),
                'count' => $count,
                'icon' => $healthCheckStatus->icon(),
                'tone' => $healthCheckStatus->tone(),
            ];
        }

        return $statuses;
    }

    /**
     * The detail page of each check of the run, keyed by its name. A check that is no longer registered has none.
     *
     * @return array<string, string>
     */
    private function detailUrls(?StoredCheckResults $storedCheckResults): array
    {
        $detailUrls = [];

        foreach ($storedCheckResults->storedCheckResults ?? [] as $storedCheckResult) {
            if (ViewHealthCheck::isRegisteredCheck($storedCheckResult->name)) {
                $detailUrls[$storedCheckResult->name] = ViewHealthCheck::getUrl(['check' => $storedCheckResult->name]);
            }
        }

        return $detailUrls;
    }

    /**
     * The translated name of a stored check, or its stored label when the check has no translation.
     */
    public static function checkLabel(StoredCheckResult $storedCheckResult): string
    {
        return self::labelFor($storedCheckResult->name, $storedCheckResult->label);
    }

    /**
     * The translated name of the check with the given name, or the given stored label when it has no translation.
     */
    public static function labelFor(string $checkName, string $storedLabel): string
    {
        return resolve(HealthCheckTexts::class)->label($checkName, $storedLabel);
    }

    /**
     * A stored summary or message in the panel's language, or as it was stored when it has no translation
     * (`HealthCheckTexts`).
     *
     * @param  'summaries'|'messages'  $group
     */
    public static function translatedText(string $group, string $storedText): string
    {
        $healthCheckTexts = resolve(HealthCheckTexts::class);

        return $group === 'summaries' ? $healthCheckTexts->summary($storedText) : $healthCheckTexts->message($storedText);
    }
}
