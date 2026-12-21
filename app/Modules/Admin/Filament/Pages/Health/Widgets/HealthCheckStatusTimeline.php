<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Health\Widgets;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\HealthCheckStatus;
use App\Modules\Admin\Services\HealthCheckStatusGroups;
use App\Modules\Admin\Services\HealthCheckTexts;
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
 * The status changes of one health check over the last 7 days, newest first, in the shared timeline: each problem with
 * its color, icon, when it happened, how long it lasted and its message in the panel's language, and the OK periods
 * in gray without details. A problem that repeated soon after itself is one entry, with how many times it happened
 * and from when to when; the entries come from `HealthCheckStatusGroups`. Above them, the share of the time spent in
 * each status and a filter between all the entries and only the problems; the entries go under their day and only the
 * newest `FIRST_SHOWN` show, `SHOWN_STEP` more each time 'Show more' is used. The check's name, the filter and how
 * many show are locked: only the widget's own actions change them.
 *
 * @phpstan-import-type StatusGroup from HealthCheckStatusGroups
 * @phpstan-import-type StatusSummary from HealthCheckStatusGroups
 *
 * @phpstan-type StatusShare array{label: string, tone: 'success'|'danger'|'warning'|'info'|'gray', percentage: float, text: string}
 * @phpstan-type TimelineEntry array{
 *     key: string,
 *     icon: Heroicon,
 *     tone: 'success'|'danger'|'warning'|'info'|'gray',
 *     title: string,
 *     date: string,
 *     ago: string,
 *     badge: array{label: string, icon: string}|null,
 *     facts: array<string, string>,
 *     detail: array{label: string, text: string}|null,
 *     day: string,
 * }
 * @phpstan-type DayGroup array{label: string, entries: list<TimelineEntry>}
 */
class HealthCheckStatusTimeline extends Widget
{
    /**
     * The days of history the timeline shows.
     */
    public const int DAYS = 7;

    /**
     * The most periods the timeline shows.
     */
    public const int LIMIT = 50;

    /**
     * The entries that show before 'Show more' is used.
     */
    public const int FIRST_SHOWN = 5;

    /**
     * The entries each use of 'Show more' adds.
     */
    public const int SHOWN_STEP = 10;

    public const string FILTER_ALL = 'all';

    public const string FILTER_PROBLEMS = 'problems';

    /**
     * The most units a duration is written with, as in '2 hours 5 minutes'.
     */
    private const int DURATION_PARTS = 2;

    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected string $view = 'admin::filament.health.health-check-status-timeline';

    #[Locked]
    public string $checkName;

    #[Locked]
    public string $filter = self::FILTER_ALL;

    #[Locked]
    public int $shown = self::FIRST_SHOWN;

    /**
     * All the entries, newest first, read once per request.
     *
     * @var list<TimelineEntry>|null
     */
    private ?array $allEntries = null;

    /**
     * The status groups and their summary, read from the history once per request for the entries and the shares.
     *
     * @var array{groups: list<StatusGroup>, summary: StatusSummary}|null
     */
    private ?array $statusData = null;

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * Shows only the problems, or all the entries again, from the newest `FIRST_SHOWN`. An unknown filter shows all.
     */
    public function setFilter(string $filter): void
    {
        $this->filter = $filter === self::FILTER_PROBLEMS ? self::FILTER_PROBLEMS : self::FILTER_ALL;
        $this->shown = self::FIRST_SHOWN;
    }

    public function showMore(): void
    {
        $this->shown += self::SHOWN_STEP;
    }

    /**
     * The entries of the filter that show, newest first, in the shape the shared timeline expects.
     *
     * @return list<TimelineEntry>
     */
    public function getEntries(): array
    {
        return \array_slice($this->filteredEntries(), 0, max(self::FIRST_SHOWN, $this->shown));
    }

    /**
     * The entries that show, under the day they started: 'Today', 'Yesterday' or the date.
     *
     * @return list<DayGroup>
     */
    public function dayGroups(): array
    {
        $groups = [];

        foreach ($this->getEntries() as $entry) {
            $lastIndex = array_key_last($groups);

            if ($lastIndex !== null && $groups[$lastIndex]['label'] === $entry['day']) {
                $groups[$lastIndex]['entries'][] = $entry;

                continue;
            }

            $groups[] = ['label' => $entry['day'], 'entries' => [$entry]];
        }

        return $groups;
    }

    /**
     * How many entries each filter has, keyed by filter.
     *
     * @return array{all: int, problems: int}
     */
    public function filterCounts(): array
    {
        return [
            self::FILTER_ALL => \count($this->allEntries()),
            self::FILTER_PROBLEMS => \count($this->problemEntries()),
        ];
    }

    /**
     * How many entries of the filter are still hidden.
     */
    public function hiddenCount(): int
    {
        return max(0, \count($this->filteredEntries()) - \count($this->getEntries()));
    }

    /**
     * The share of the last 7 days the check spent in each status, the longest first, from its first run in them
     * until now. A problem also says how long it lasted. Empty without runs.
     *
     * @return list<StatusShare>
     */
    public function statusShares(): array
    {
        $secondsByStatus = $this->statusData()['summary']['secondsByStatus'];
        $totalSeconds = array_sum($secondsByStatus);

        if ($totalSeconds === 0) {
            return [];
        }

        arsort($secondsByStatus);
        $shares = [];

        foreach ($secondsByStatus as $status => $seconds) {
            $healthCheckStatus = HealthCheckStatus::fromStored($status);
            $percentage = round($seconds / $totalSeconds * 100, 1);
            $parameters = [
                'status' => $healthCheckStatus->label(),
                'percentage' => (string) Number::format($percentage, maxPrecision: 1, locale: App::getLocale()),
                'duration' => $this->duration($seconds),
            ];

            $shares[] = [
                'label' => $healthCheckStatus->label(),
                'tone' => $healthCheckStatus->tone(),
                'percentage' => $percentage,
                'text' => TranslatedText::of($healthCheckStatus === HealthCheckStatus::Ok
                    ? 'admin/health.detail.timeline.time_in_status'
                    : 'admin/health.detail.timeline.time_in_status_with_duration', $parameters),
            ];
        }

        return $shares;
    }

    /**
     * @return list<TimelineEntry>
     */
    private function filteredEntries(): array
    {
        return $this->filter === self::FILTER_PROBLEMS ? $this->problemEntries() : $this->allEntries();
    }

    /**
     * @return list<TimelineEntry>
     */
    private function problemEntries(): array
    {
        return array_values(array_filter($this->allEntries(), static fn (array $entry): bool => $entry['tone'] !== 'gray'));
    }

    /**
     * @return list<TimelineEntry>
     */
    private function allEntries(): array
    {
        if ($this->allEntries !== null) {
            return $this->allEntries;
        }

        $dateFormat = TranslatedText::of('admin/scheduled-tasks.date_format');
        $dayFormat = TranslatedText::of('admin/monitoring.digest.date_format');

        return $this->allEntries = array_map(
            fn (array $statusGroup): array => $this->entry($statusGroup, $dateFormat, $dayFormat),
            $this->statusData()['groups'],
        );
    }

    /**
     * @return array{groups: list<StatusGroup>, summary: StatusSummary}
     */
    private function statusData(): array
    {
        return $this->statusData ??= resolve(HealthCheckStatusGroups::class)->forCheckWithSummary($this->checkName, self::DAYS, self::LIMIT);
    }

    private function duration(int $seconds): string
    {
        return CarbonInterval::seconds($seconds)->cascade()->forHumans(['parts' => self::DURATION_PARTS]);
    }

    private function dayLabel(CarbonImmutable $date, string $dayFormat): string
    {
        return match (true) {
            $date->isToday() => TranslatedText::of('admin/health.detail.timeline.today'),
            $date->isYesterday() => TranslatedText::of('admin/health.detail.timeline.yesterday'),
            default => $date->translatedFormat($dayFormat),
        };
    }

    /**
     * @param  StatusGroup  $statusGroup
     * @return TimelineEntry
     */
    private function entry(array $statusGroup, string $dateFormat, string $dayFormat): array
    {
        $healthCheckStatus = HealthCheckStatus::fromStored($statusGroup['status']);
        $startedAt = $statusGroup['startedAt'];
        $endedAt = $statusGroup['endedAt'];
        $isRepeated = $statusGroup['occurrences'] > 1;
        $message = $healthCheckStatus === HealthCheckStatus::Ok ? '' : resolve(HealthCheckTexts::class)->message($statusGroup['message'] ?? '');
        $duration = $this->duration($statusGroup['durationSeconds']);

        return [
            'key' => $statusGroup['status'].'-'.$startedAt->getTimestamp(),
            'icon' => $healthCheckStatus->icon(),
            'tone' => $healthCheckStatus === HealthCheckStatus::Ok ? 'gray' : $healthCheckStatus->tone(),
            'title' => $healthCheckStatus->label(),
            'date' => $isRepeated && $endedAt instanceof CarbonImmutable
                ? TranslatedText::of('admin/health.detail.timeline.between', ['from' => $startedAt->translatedFormat($dateFormat), 'until' => $endedAt->translatedFormat($dateFormat)])
                : $startedAt->translatedFormat($dateFormat),
            'ago' => $startedAt->diffForHumans(),
            'badge' => $isRepeated
                ? ['label' => trans_choice('admin/health.detail.timeline.repeated', $statusGroup['occurrences']), 'icon' => 'heroicon-m-arrow-path']
                : null,
            'facts' => $endedAt instanceof CarbonImmutable
                ? [TranslatedText::of('admin/health.detail.timeline.total_duration') => $duration]
                : [TranslatedText::of('admin/health.detail.timeline.ongoing') => TranslatedText::of('admin/health.detail.header.since', ['time' => $startedAt->diffForHumans()])],
            'detail' => $message === '' ? null : ['label' => TranslatedText::of('admin/health.detail.timeline.message'), 'text' => $message],
            'day' => $this->dayLabel($statusGroup['lastStartedAt'], $dayFormat),
        ];
    }
}
