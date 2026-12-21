<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Health;

use App\Modules\Admin\Enums\HealthCheckStatus;
use App\Modules\Admin\Filament\Concerns\DrawsTrendLines;
use App\Modules\Admin\Filament\Concerns\FormatsLocalizedNumbers;
use App\Modules\Admin\Filament\Concerns\HasPageDescription;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Services\HealthBoardSummary;
use App\Modules\Admin\Services\HealthCheckBoard;
use App\Modules\Admin\Services\HealthCheckHourlyMarks;
use App\Modules\Admin\Services\HealthCheckTexts;
use App\Modules\Admin\Services\MonitoringNavigationCounts;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Override;
use ShuvroRoy\FilamentSpatieLaravelHealth\Pages\HealthCheckResults as PluginHealthCheckResults;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResults;

/**
 * The Health page of the laravel-health plugin, in the panel's language. `health:check` stores the checks'
 * labels, summaries and messages in English, so `HealthCheckTexts` translates them when shown. Its own view is a
 * status board (`HealthCheckBoard`) in sections, like the Scheduled tasks page: a summary with the oldest problem and
 * three figures (`HealthBoardSummary`), the hourly marks of the last 24 hours (`HealthCheckHourlyMarks`), the checks
 * that need attention and the others by area. A saved run (`?run=`) shows only its own summary, without the history.
 *
 * @phpstan-import-type BoardSummary from HealthBoardSummary
 *
 * @phpstan-type SummaryFact array{key: string, label: string, value: string, tone: 'danger'|'gray', link: array{label: string, url: string}|null, note: string|null, trendPoints: string|null}
 * @phpstan-type SummaryAlert array{title: string, detail: string|null, tone: 'success'|'danger'|'warning'|'gray', icon: Heroicon, link: array{label: string, url: string}|null}
 */
class HealthCheckResults extends PluginHealthCheckResults
{
    use DrawsTrendLines;
    use FormatsLocalizedNumbers;
    use HasPageDescription;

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

    #[Override]
    public function getSubheading(): HtmlString
    {
        return self::pageDescription(TranslatedText::of('admin/health.description'));
    }

    /**
     * The plugin's actions, as secondary buttons so they do not compete with the problems on the page.
     *
     * @return array<Action|ActionGroup>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return array_map(
            static fn (Action|ActionGroup $action): Action|ActionGroup => $action instanceof Action ? $action->color('gray') : $action,
            parent::getHeaderActions(),
        );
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
        $detailUrls = $isSavedRun ? [] : $this->detailUrls($storedCheckResults);
        $boardSummary = $isSavedRun || ! $storedCheckResults instanceof StoredCheckResults
            ? null
            : resolve(HealthBoardSummary::class)->forRun($storedCheckResults, $board['needsAttention']);

        return [
            'summaryDescription' => match (true) {
                ! $lastRanAt instanceof CarbonImmutable => null,
                $isSavedRun => TranslatedText::of('admin/health.board.saved_run', ['date' => $lastRanAt->isoFormat('LLL')]),
                default => trans_choice('admin/health.board.summary.description', \count($storedCheckResults->storedCheckResults ?? []), [
                    'time' => $lastRanAt->diffForHumans(),
                ]),
            },
            'alert' => $this->alert($board['overallStatus'], \count($board['needsAttention']), $boardSummary, $detailUrls),
            'facts' => $boardSummary === null ? [] : $this->facts($boardSummary, $storedCheckResults, $detailUrls),
            'hours' => $boardSummary === null ? null : resolve(HealthCheckHourlyMarks::class)->forLastHours(),
            'statuses' => $this->statusSummary($board['statusCounts']),
            'checksWithProblems' => $board['needsAttention'],
            'areas' => $board['areas'],
            'detailUrls' => $detailUrls,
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
     * The line at the top of the summary: how many checks need attention with the one that has been in its problem the
     * longest and a link to it, or that all is well. A saved run has no history, so it says only how it went.
     *
     * @param  BoardSummary|null  $boardSummary
     * @param  array<string, string>  $detailUrls
     * @return SummaryAlert
     */
    private function alert(HealthCheckStatus $healthCheckStatus, int $needsAttentionCount, ?array $boardSummary, array $detailUrls): array
    {
        $oldestProblem = $boardSummary['oldestProblem'] ?? null;
        $tone = $needsAttentionCount > 0 ? $healthCheckStatus->tone() : HealthCheckStatus::Ok->tone();
        $detailUrl = $oldestProblem === null ? null : ($detailUrls[$oldestProblem['checkName']] ?? null);

        return [
            'title' => $this->headline($healthCheckStatus, $needsAttentionCount),
            'detail' => $oldestProblem === null ? null : trans_choice('admin/health.board.summary.longest', $needsAttentionCount, [
                'check' => $oldestProblem['label'],
                'date' => $oldestProblem['since']->translatedFormat(TranslatedText::of('admin/monitoring.digest.date_format')),
                'ago' => $oldestProblem['since']->diffForHumans(),
            ]),
            'tone' => $tone,
            'icon' => $needsAttentionCount > 0 ? $healthCheckStatus->icon() : HealthCheckStatus::Ok->icon(),
            'link' => $detailUrl === null ? null : ['label' => TranslatedText::of('admin/health.board.summary.view_problem'), 'url' => $detailUrl],
        ];
    }

    /**
     * The three figures of the summary: the uptime with its line of the last 24 hours, the measurement closest to its
     * failure limit and the open incidents of the checks.
     *
     * @param  BoardSummary  $boardSummary
     * @param  array<string, string>  $detailUrls
     * @return list<SummaryFact>
     */
    private function facts(array $boardSummary, StoredCheckResults $storedCheckResults, array $detailUrls): array
    {
        $uptime = $boardSummary['uptime'];
        $hourlyUptime = array_values(array_filter($uptime['hourly'], static fn (?float $percentage): bool => $percentage !== null));
        $closestMeasurement = $boardSummary['closestMeasurement'];
        $openIncidents = $boardSummary['openIncidents'];

        return [
            [
                'key' => 'uptime',
                'label' => TranslatedText::of('admin/health.board.summary.uptime'),
                'value' => $uptime['last24Hours'] === null
                    ? TranslatedText::of('admin/health.board.summary.no_runs')
                    : self::formattedNumber($uptime['last24Hours'], 1).' %',
                'tone' => 'gray',
                'link' => null,
                'note' => $uptime['last7Days'] === null ? null : TranslatedText::of('admin/health.board.summary.uptime_week', [
                    'percentage' => self::formattedNumber($uptime['last7Days'], 1),
                ]),
                'trendPoints' => \count($hourlyUptime) > 1 ? self::trendPoints($hourlyUptime) : null,
            ],
            $closestMeasurement === null ? [
                'key' => 'closest_measurement',
                'label' => TranslatedText::of('admin/health.board.summary.closest_measurement'),
                'value' => TranslatedText::of('admin/health.board.summary.no_limits'),
                'tone' => 'gray',
                'link' => null,
                'note' => null,
                'trendPoints' => null,
            ] : [
                'key' => 'closest_measurement',
                'label' => TranslatedText::of('admin/health.board.summary.closest_measurement'),
                'value' => TranslatedText::of('admin/health.detail.measurements.units.'.$closestMeasurement['measurement']->unit, [
                    'value' => self::formattedNumber($closestMeasurement['measurement']->value, 2),
                ]),
                'tone' => $closestMeasurement['failureShare'] >= 1.0 ? 'danger' : 'gray',
                'link' => isset($detailUrls[$closestMeasurement['checkName']]) ? [
                    'label' => $this->storedLabel($storedCheckResults, $closestMeasurement['checkName']),
                    'url' => $detailUrls[$closestMeasurement['checkName']],
                ] : null,
                'note' => TranslatedText::of('admin/health.board.summary.closest_measurement_detail', [
                    'measurement' => TranslatedText::of($closestMeasurement['measurement']->label, ['table' => (string) $closestMeasurement['measurement']->subject]),
                    'share' => self::formattedNumber($closestMeasurement['failureShare'] * 100, 0),
                ]),
                'trendPoints' => null,
            ],
            [
                'key' => 'open_incidents',
                'label' => TranslatedText::of('admin/health.board.summary.open_incidents'),
                'value' => (string) $openIncidents['count'],
                'tone' => $openIncidents['count'] > 0 ? 'danger' : 'gray',
                'link' => null,
                'note' => $openIncidents['count'] > 0
                    ? implode(', ', $openIncidents['labels'])
                    : TranslatedText::of('admin/health.board.summary.no_open_incidents'),
                'trendPoints' => null,
            ],
        ];
    }

    /**
     * The translated name of a check of the run.
     */
    private function storedLabel(StoredCheckResults $storedCheckResults, string $checkName): string
    {
        $storedCheckResult = $storedCheckResults->storedCheckResults->first(static fn (StoredCheckResult $storedCheckResult): bool => $storedCheckResult->name === $checkName);

        return $storedCheckResult instanceof StoredCheckResult ? self::checkLabel($storedCheckResult) : $checkName;
    }

    /**
     * The status counts as the shared `status-summary` component takes them, without the statuses no check is in.
     *
     * @param  array<string, int>  $statusCounts
     * @return list<array{key: string, label: string, count: int, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'}>
     */
    private function statusSummary(array $statusCounts): array
    {
        $statuses = [];

        foreach (array_filter($statusCounts, static fn (int $count): bool => $count > 0) as $storedStatus => $count) {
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
