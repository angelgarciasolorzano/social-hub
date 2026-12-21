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
use Livewire\Attributes\Locked;
use Override;

/**
 * The status changes of one health check over the last 7 days, newest first, in the shared timeline: each problem with
 * its color, icon, when it happened, how long it lasted and its message in the panel's language, and the OK periods
 * in gray without details. A problem that repeated soon after itself is one entry, with how many times it happened
 * and from when to when; the entries come from `HealthCheckStatusGroups`. The check's name is locked.
 *
 * @phpstan-import-type StatusGroup from HealthCheckStatusGroups
 *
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
 * }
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

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The entries, newest first, in the shape the shared timeline expects.
     *
     * @return list<TimelineEntry>
     */
    public function getEntries(): array
    {
        $dateFormat = TranslatedText::of('admin/scheduled-tasks.date_format');

        return array_map(
            fn (array $statusGroup): array => $this->entry($statusGroup, $dateFormat),
            resolve(HealthCheckStatusGroups::class)->forCheck($this->checkName, self::DAYS, self::LIMIT),
        );
    }

    /**
     * @param  StatusGroup  $statusGroup
     * @return TimelineEntry
     */
    private function entry(array $statusGroup, string $dateFormat): array
    {
        $healthCheckStatus = HealthCheckStatus::fromStored($statusGroup['status']);
        $startedAt = $statusGroup['startedAt'];
        $endedAt = $statusGroup['endedAt'];
        $isRepeated = $statusGroup['occurrences'] > 1;
        $message = $healthCheckStatus === HealthCheckStatus::Ok ? '' : resolve(HealthCheckTexts::class)->message($statusGroup['message'] ?? '');
        $duration = CarbonInterval::seconds($statusGroup['durationSeconds'])->cascade()->forHumans(['parts' => self::DURATION_PARTS]);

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
        ];
    }
}
