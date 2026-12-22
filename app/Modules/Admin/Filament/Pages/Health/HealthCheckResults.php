<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Health;

use App\Modules\Admin\Data\HealthCheckMeasurementData;
use App\Modules\Admin\Data\HealthCheckResultData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\HealthCheckArea;
use App\Modules\Admin\Enums\HealthCheckStatus;
use App\Modules\Admin\Enums\MonitoringIncidentKind;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Concerns\DrawsTrendLines;
use App\Modules\Admin\Filament\Concerns\FormatsLocalizedNumbers;
use App\Modules\Admin\Filament\Concerns\HasPageDescription;
use App\Modules\Admin\Filament\Pages\Backups\BackupManagement;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Services\HealthBoardSummary;
use App\Modules\Admin\Services\HealthCheckBoard;
use App\Modules\Admin\Services\HealthCheckHistory;
use App\Modules\Admin\Services\HealthCheckHourlyMarks;
use App\Modules\Admin\Services\HealthCheckMeasurements;
use App\Modules\Admin\Services\HealthChecksRunner;
use App\Modules\Admin\Services\HealthCheckTexts;
use App\Modules\Admin\Services\MonitoringNavigationCounts;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\HtmlString;
use Override;
use Spatie\Health\ResultStores\ResultStore;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResults;

/**
 * The Health page: the latest run of `spatie/laravel-health`, in the panel's language. `admin.monitoring.view` opens
 * it, and 'Run the checks' (`admin.monitoring.runChecks`) runs them all through `HealthChecksRunner`, which audits it. `health:check` stores the checks'
 * labels, summaries and messages in English, so `HealthCheckTexts` translates them when shown. Its own view is a
 * status board (`HealthCheckBoard`) in sections, like the Scheduled tasks page: a summary with the oldest problem and
 * three figures (`HealthBoardSummary`), the hourly marks of the last 24 hours (`HealthCheckHourlyMarks`), the checks
 * that need attention and the others by area.
 *
 * @phpstan-import-type BoardSummary from HealthBoardSummary
 * @phpstan-import-type OpenIncidents from HealthBoardSummary
 *
 * @phpstan-type SummaryFact array{key: string, label: string, value: string, tone: 'danger'|'gray', link: array{label: string, url: string}|null, note: string|null, trendPoints: string|null}
 * @phpstan-type AttentionCard array{since: string|null, sinceDate: string|null, lastRun: string|null, incidentUrl: string|null, related: list<array{label: string, url: string}>}
 * @phpstan-type MeasurementBar array{percentage: float, tone: 'success'|'warning'|'danger', text: string}
 * @phpstan-type SummaryAlert array{title: string, detail: string|null, tone: 'success'|'danger'|'warning'|'gray', icon: Heroicon, link: array{label: string, url: string}|null}
 */
class HealthCheckResults extends Page
{
    use DrawsTrendLines;
    use FormatsLocalizedNumbers;
    use HasPageDescription;

    /**
     * The checks run every minute, so a latest run older than this means they stopped running.
     */
    private const int STALE_AFTER_MINUTES = 5;

    #[Override]
    protected static ?string $slug = 'health-check-results';

    #[Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    #[Override]
    protected static ?int $navigationSort = 1;

    #[Override]
    protected string $view = 'admin::filament.health.health-check-results';

    public static function canAccess(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    #[Override]
    public static function getNavigationGroup(): string
    {
        return TranslatedText::of('admin/monitoring.navigation_group');
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return TranslatedText::of('admin/health.navigation_label');
    }

    #[Override]
    public function getTitle(): string
    {
        return TranslatedText::of('admin/health.navigation_label');
    }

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
     * 'Run the checks', as a secondary button so it does not compete with the problems on the page.
     *
     * @return list<Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('runChecks')
                ->label(fn (): string => TranslatedText::of('admin/health.detail.actions.run_checks'))
                ->icon('heroicon-m-arrow-path')
                ->color('gray')
                ->authorize(static function (): bool {
                    $authenticatedUser = Filament::auth()->user();

                    return $authenticatedUser instanceof User
                        && $authenticatedUser->can(AdminPermission::AdminMonitoringRunChecks->value);
                })
                ->action(static function (HealthChecksRunner $healthChecksRunner): void {
                    $authenticatedUser = Filament::auth()->user();
                    throw_unless($authenticatedUser instanceof User, AuthorizationException::class);

                    $healthChecksRunner->run($authenticatedUser);

                    Notification::make()
                        ->title(TranslatedText::of('admin/health.detail.actions.checks_ran'))
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * The board of the latest run, ready to print. `isStale` is a latest run too old for checks that run every minute.
     *
     * @return array<string, mixed>
     */
    #[Override]
    protected function getViewData(): array
    {
        $storedCheckResults = resolve(ResultStore::class)->latestResults();
        $lastRanAt = $storedCheckResults instanceof StoredCheckResults ? CarbonImmutable::instance($storedCheckResults->finishedAt) : null;
        $board = resolve(HealthCheckBoard::class)->forRun($storedCheckResults);
        $detailUrls = $this->detailUrls($storedCheckResults);
        $boardSummary = $storedCheckResults instanceof StoredCheckResults
            ? resolve(HealthBoardSummary::class)->forRun($storedCheckResults, $board['needsAttention'])
            : null;

        return [
            'summaryDescription' => $lastRanAt instanceof CarbonImmutable
                ? trans_choice('admin/health.board.summary.description', \count($storedCheckResults->storedCheckResults ?? []), [
                    'time' => $lastRanAt->diffForHumans(),
                ])
                : null,
            'alert' => $this->alert($board['overallStatus'], \count($board['needsAttention']), $boardSummary, $detailUrls),
            'facts' => $boardSummary === null ? [] : $this->facts($boardSummary, $storedCheckResults, $detailUrls),
            'hours' => $boardSummary === null ? null : resolve(HealthCheckHourlyMarks::class)->forLastHours(),
            'statuses' => $this->statusSummary($board['statusCounts']),
            'checksWithProblems' => $board['needsAttention'],
            'attentionCards' => $this->attentionCards($board['needsAttention']),
            'areas' => $this->allChecksByArea($board['needsAttention'], $board['areas']),
            'measurementBars' => $this->measurementBars($storedCheckResults),
            'detailUrls' => $detailUrls,
            'lastRanAt' => $lastRanAt,
            'isStale' => $lastRanAt?->lt(now()->subMinutes(self::STALE_AFTER_MINUTES)) === true,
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
     * longest and a link to it, or that all is well. Without a run there is no summary, so it says only how it went.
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
                'link' => $this->openIncidentsLink($openIncidents),
                'note' => $this->openIncidentsNote($openIncidents),
                'trendPoints' => null,
            ],
        ];
    }

    /**
     * What the card of each check that needs attention adds to its message, by check name: since when it is in its
     * status, its last run, its open failure incident (when the administrator may see incidents) and the pages
     * related to it that the administrator may open.
     *
     * @param  list<HealthCheckResultData>  $checksNeedingAttention
     * @return array<string, AttentionCard>
     */
    private function attentionCards(array $checksNeedingAttention): array
    {
        if ($checksNeedingAttention === []) {
            return [];
        }

        $healthCheckHistory = resolve(HealthCheckHistory::class);
        $checkNames = array_map(static fn (HealthCheckResultData $healthCheckResultData): string => $healthCheckResultData->name, $checksNeedingAttention);
        $incidentUrls = MonitoringIncidentResource::canViewAny() ? $this->openIncidentUrls($checkNames) : [];
        $dateFormat = TranslatedText::of('admin/monitoring.digest.date_format');
        $attentionCards = [];

        foreach ($checkNames as $checkName) {
            $since = $healthCheckHistory->statusSince($checkName);
            $lastRunAt = $healthCheckHistory->latest($checkName)?->created_at;

            $attentionCards[$checkName] = [
                'since' => $since?->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE),
                'sinceDate' => $since?->translatedFormat($dateFormat),
                'lastRun' => $lastRunAt?->diffForHumans(),
                'incidentUrl' => $incidentUrls[$checkName] ?? null,
                'related' => $this->relatedLinks($checkName),
            ];
        }

        return $attentionCards;
    }

    /**
     * The link to the newest unresolved failure incident of each of the given checks that has one, by check name.
     *
     * @param  list<string>  $checkNames
     * @return array<string, string>
     */
    private function openIncidentUrls(array $checkNames): array
    {
        return MonitoringIncident::query()
            ->unresolved()
            ->where('target_type', MonitoringTargetType::HealthCheck)
            ->where('kind', MonitoringIncidentKind::Failure)
            ->whereIn('target_key', $checkNames)
            ->latest('opened_at')
            ->orderByDesc('id')
            ->get()
            ->unique('target_key')
            ->mapWithKeys(static fn (MonitoringIncident $monitoringIncident): array => [
                $monitoringIncident->target_key => MonitoringIncidentResource::getUrl('view', ['record' => $monitoringIncident]),
            ])
            ->all();
    }

    /**
     * The pages related to a check that the administrator may open: Backups for the backups check and Scheduled
     * tasks for the checks that report on the scheduler, as on the check's detail page.
     *
     * @return list<array{label: string, url: string}>
     */
    private function relatedLinks(string $checkName): array
    {
        return match (true) {
            $checkName === 'Backups' && BackupManagement::canAccess() => [
                ['label' => TranslatedText::of('admin/health.detail.related.backups'), 'url' => BackupManagement::getUrl()],
            ],
            \in_array($checkName, ['Schedule', 'ScheduledTasks'], true) && ScheduledTasks::canAccess() => [
                ['label' => TranslatedText::of('admin/health.detail.related.scheduled_tasks'), 'url' => ScheduledTasks::getUrl()],
            ],
            default => [],
        };
    }

    /**
     * Every check of the run grouped by area, the ones that need attention included, in the order of each area.
     *
     * @param  list<HealthCheckResultData>  $checksNeedingAttention
     * @param  list<array{area: HealthCheckArea, checks: list<HealthCheckResultData>}>  $areas
     * @return list<array{area: HealthCheckArea, checks: list<HealthCheckResultData>}>
     */
    private function allChecksByArea(array $checksNeedingAttention, array $areas): array
    {
        $checks = collect([...$checksNeedingAttention, ...array_merge(...array_column($areas, 'checks'))]);
        $allChecksByArea = [];

        foreach (HealthCheckArea::cases() as $healthCheckArea) {
            $positions = array_flip($healthCheckArea->checkNames());
            $areaChecks = $checks
                ->where('area', $healthCheckArea)
                ->sortBy(static fn (HealthCheckResultData $healthCheckResultData): int => $positions[$healthCheckResultData->name] ?? PHP_INT_MAX);

            if ($areaChecks->isNotEmpty()) {
                $allChecksByArea[] = ['area' => $healthCheckArea, 'checks' => array_values($areaChecks->all())];
            }
        }

        return $allChecksByArea;
    }

    /**
     * The bar of each check of the run that measures something against a failure limit, by check name: its
     * measurement closest to that limit, a percentage out of 100 when it is one and out of the limit otherwise,
     * amber from the warning limit and red from the failure limit.
     *
     * @return array<string, MeasurementBar>
     */
    private function measurementBars(?StoredCheckResults $storedCheckResults): array
    {
        if (! $storedCheckResults instanceof StoredCheckResults) {
            return [];
        }

        $healthCheckMeasurements = resolve(HealthCheckMeasurements::class);
        $measurementBars = [];

        foreach ($storedCheckResults->storedCheckResults as $storedCheckResult) {
            $measurement = null;
            $failureAt = 0.0;

            foreach ($healthCheckMeasurements->forResult($storedCheckResult->name, $storedCheckResult->meta) as $healthCheckMeasurementData) {
                $measurementFailureAt = $healthCheckMeasurementData->failureAt;

                if ($measurementFailureAt === null || $measurementFailureAt <= 0.0) {
                    continue;
                }

                if (! $measurement instanceof HealthCheckMeasurementData || $healthCheckMeasurementData->value / $measurementFailureAt > $measurement->value / $failureAt) {
                    $measurement = $healthCheckMeasurementData;
                    $failureAt = $measurementFailureAt;
                }
            }

            if (! $measurement instanceof HealthCheckMeasurementData) {
                continue;
            }

            $scale = $measurement->unit === HealthCheckMeasurementData::UNIT_PERCENT ? 100.0 : $failureAt;

            $measurementBars[$storedCheckResult->name] = [
                'percentage' => round(min(max($measurement->value / $scale, 0.0), 1.0) * 100, 1),
                'tone' => match (true) {
                    $measurement->value >= $failureAt => 'danger',
                    $measurement->warningAt !== null && $measurement->value >= $measurement->warningAt => 'warning',
                    default => 'success',
                },
                'text' => TranslatedText::of('admin/health.board.summary.closest_measurement_detail', [
                    'measurement' => TranslatedText::of($measurement->label, ['table' => (string) $measurement->subject]),
                    'share' => self::formattedNumber($measurement->value / $failureAt * 100, 0),
                ]),
            ];
        }

        return $measurementBars;
    }

    /**
     * The link of the open incidents figure, for an administrator who may see incidents: the oldest open incident,
     * named by its check, or the list of incidents when none is open.
     *
     * @param  OpenIncidents  $openIncidents
     * @return array{label: string, url: string}|null
     */
    private function openIncidentsLink(array $openIncidents): ?array
    {
        if (! MonitoringIncidentResource::canViewAny()) {
            return null;
        }

        $oldestIncident = $openIncidents['oldest'];

        return $oldestIncident instanceof MonitoringIncident
            ? ['label' => $oldestIncident->targetLabel(), 'url' => MonitoringIncidentResource::getUrl('view', ['record' => $oldestIncident])]
            : ['label' => TranslatedText::of('admin/health.board.summary.view_incidents'), 'url' => MonitoringIncidentResource::getUrl()];
    }

    /**
     * What the open incidents figure adds: since when the oldest one is open, how many were acknowledged and the
     * other checks with one, or, when none is open, when the last one was resolved.
     *
     * @param  OpenIncidents  $openIncidents
     */
    private function openIncidentsNote(array $openIncidents): string
    {
        $oldestIncident = $openIncidents['oldest'];

        if (! $oldestIncident instanceof MonitoringIncident) {
            $lastResolvedAt = $openIncidents['lastResolvedAt'];

            return implode(' · ', array_filter([
                TranslatedText::of('admin/health.board.summary.no_open_incidents'),
                $lastResolvedAt instanceof CarbonImmutable
                    ? TranslatedText::of('admin/health.board.summary.last_resolved', ['time' => $lastResolvedAt->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE)])
                    : null,
            ], static fn (?string $text): bool => $text !== null));
        }

        $otherLabels = array_values(array_diff($openIncidents['labels'], [$oldestIncident->targetLabel()]));

        return implode(' · ', array_filter([
            trans_choice('admin/health.board.summary.open_incident_since', $openIncidents['count'], [
                'time' => $oldestIncident->opened_at->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE),
            ]),
            trans_choice('admin/health.board.summary.open_incidents_acknowledged', $openIncidents['acknowledgedCount'], [
                'acknowledged' => $openIncidents['acknowledgedCount'],
                'count' => $openIncidents['count'],
            ]),
            $otherLabels === [] ? null : TranslatedText::of('admin/health.board.summary.open_incidents_others', ['checks' => implode(', ', $otherLabels)]),
        ], static fn (?string $text): bool => $text !== null));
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
