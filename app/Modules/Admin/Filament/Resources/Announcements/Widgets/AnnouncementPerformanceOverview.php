<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Widgets;

use App\Modules\Admin\Filament\Concerns\BuildsDailyActivityCharts;
use App\Modules\Admin\Filament\Resources\Announcements\Concerns\DescribesAnnouncementPresentation;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementClick;
use App\Modules\Announcement\Models\AnnouncementDismissal;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Override;

class AnnouncementPerformanceOverview extends StatsOverviewWidget
{
    use BuildsDailyActivityCharts;
    use DescribesAnnouncementPresentation;

    /**
     * The most days the charts of closes and clicks cover, counted back from today or from the day the announcement ended.
     */
    public const int MAX_CHART_DAYS = 30;

    public ?Model $record = null;

    #[Override]
    protected ?string $pollingInterval = null;

    #[Override]
    protected function getHeading(): string
    {
        return TranslatedText::of('admin/announcements.widgets.performance.heading');
    }

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && Gate::forUser($authenticatedUser)->allows('view', Announcement::class);
    }

    /**
     * @return array<Stat>
     */
    #[Override]
    protected function getStats(): array
    {
        $announcement = $this->record;

        if (! $announcement instanceof Announcement) {
            return [];
        }

        return [
            $this->visibilityStat($announcement),
            $this->dismissalsStat($announcement),
            $this->clicksStat($announcement),
            $this->reachStat($announcement),
        ];
    }

    /**
     * Whether users see the announcement now, and when that changes.
     */
    private function visibilityStat(Announcement $announcement): Stat
    {
        $label = TranslatedText::of('admin/announcements.widgets.performance.visibility');
        $status = self::statusForRecord($announcement);
        $now = CarbonImmutable::now();

        if ($status !== AnnouncementStatus::Approved) {
            return Stat::make($label, TranslatedText::of('admin/announcements.widgets.performance.not_shown'))
                ->description(TranslatedText::of('admin/announcements.widgets.performance.not_approved', [
                    'status' => self::statusLabel($status) ?? '',
                ]))
                ->descriptionIcon(Heroicon::OutlinedEyeSlash)
                ->color('gray');
        }

        if ($announcement->starts_at->isAfter($now)) {
            return Stat::make($label, TranslatedText::of('admin/announcements.widgets.performance.scheduled'))
                ->description(TranslatedText::of('admin/announcements.widgets.performance.starts_in', [
                    'time' => $announcement->starts_at->diffForHumans(),
                ]))
                ->descriptionIcon(Heroicon::OutlinedCalendarDays)
                ->color('info');
        }

        if ($announcement->ends_at instanceof CarbonImmutable && ! $announcement->ends_at->isAfter($now)) {
            return Stat::make($label, TranslatedText::of('admin/announcements.widgets.performance.ended'))
                ->description(TranslatedText::of('admin/announcements.widgets.performance.ended_ago', [
                    'time' => $announcement->ends_at->diffForHumans(),
                ]))
                ->descriptionIcon(Heroicon::OutlinedClock)
                ->color('gray');
        }

        return Stat::make($label, TranslatedText::of('admin/announcements.widgets.performance.visible'))
            ->description($announcement->ends_at instanceof CarbonImmutable
                ? TranslatedText::of('admin/announcements.widgets.performance.visible_until', [
                    'time' => $announcement->ends_at->diffForHumans(),
                ])
                : TranslatedText::of('admin/announcements.widgets.performance.visible_no_end'))
            ->descriptionIcon(Heroicon::OutlinedEye)
            ->color('success');
    }

    /**
     * How many signed-in users closed the announcement, per day since it started, at most the last 30 days.
     */
    private function dismissalsStat(Announcement $announcement): Stat
    {
        $dismissalCount = $this->dismissalQuery($announcement)->count();
        [$startDate, $chartDays] = $this->chartWindow($announcement);

        return Stat::make(TranslatedText::of('admin/announcements.widgets.performance.dismissals'), $dismissalCount)
            ->description($dismissalCount === 0
                ? TranslatedText::of('admin/announcements.widgets.performance.dismissals_empty')
                : TranslatedText::of('admin/announcements.widgets.performance.dismissals_description', ['days' => $chartDays]))
            ->chart($this->getDailyActivityChartData(
                $this->dismissalQuery($announcement),
                $startDate,
                $startDate->addDays($chartDays),
                $chartDays,
            ))
            ->color('gray');
    }

    /**
     * How many signed-in users clicked the announcement's button, per day over the same days as the closes, and which
     * share of its audience they are. There is nothing to count without a button, nor on the guest banner, whose
     * visitors are not signed in.
     */
    private function clicksStat(Announcement $announcement): Stat
    {
        $label = TranslatedText::of('admin/announcements.widgets.performance.clicks');

        if ($announcement->display->isForGuests()) {
            return Stat::make($label, '—')
                ->description(TranslatedText::of('admin/announcements.widgets.performance.clicks_guests'))
                ->color('gray');
        }

        if (! $announcement->hasButton()) {
            return Stat::make($label, '—')
                ->description(TranslatedText::of('admin/announcements.widgets.performance.clicks_no_button'))
                ->color('gray');
        }

        $clickCount = $this->clickQuery($announcement)->count();
        $audienceCount = $this->audienceCount($announcement);
        [$startDate, $chartDays] = $this->chartWindow($announcement);

        $stat = Stat::make($label, $clickCount)
            ->chart($this->getDailyActivityChartData(
                $this->clickQuery($announcement),
                $startDate,
                $startDate->addDays($chartDays),
                $chartDays,
            ))
            ->color('success');

        if ($clickCount === 0 || $audienceCount === 0) {
            return $stat->description(TranslatedText::of('admin/announcements.widgets.performance.clicks_empty'));
        }

        $clickerCount = min($audienceCount, $clickCount);
        $rate = Number::percentage($clickerCount / $audienceCount * 100, locale: App::getLocale());

        return $stat
            ->description(TranslatedText::of('admin/announcements.widgets.performance.clicks_rate', [
                'rate' => \is_string($rate) ? $rate : '—',
                'users' => $clickerCount,
                'audience' => $audienceCount,
            ]))
            ->descriptionIcon(Heroicon::OutlinedCursorArrowRays);
    }

    /**
     * The share of the signed-in users of its audience who closed the announcement. Guests close the banner in their
     * browser, so it has no reach to show.
     */
    private function reachStat(Announcement $announcement): Stat
    {
        $label = TranslatedText::of('admin/announcements.widgets.performance.reach');

        if ($announcement->display->isForGuests()) {
            return Stat::make($label, '—')
                ->description(TranslatedText::of('admin/announcements.widgets.performance.reach_guests'))
                ->color('gray');
        }

        $audienceCount = $this->audienceCount($announcement);

        if ($audienceCount === 0) {
            return Stat::make($label, '—')
                ->description(TranslatedText::of('admin/announcements.widgets.performance.reach_unavailable'))
                ->color('gray');
        }

        $closerCount = min($audienceCount, $this->dismissalQuery($announcement)->count());
        $reach = Number::percentage($closerCount / $audienceCount * 100, locale: App::getLocale());

        return Stat::make($label, \is_string($reach) ? $reach : '—')
            ->description(TranslatedText::of('admin/announcements.widgets.performance.reach_description', [
                'users' => $closerCount,
                'audience' => $audienceCount,
            ]))
            ->descriptionIcon(Heroicon::OutlinedUsers)
            ->color('info');
    }

    /**
     * The days the charts cover: from the day the announcement started to today, or to the day it ended, at most the
     * last `MAX_CHART_DAYS` days.
     *
     * @return array{CarbonImmutable, int} The first day of the chart and how many days it covers.
     */
    private function chartWindow(Announcement $announcement): array
    {
        $lastChartDay = CarbonImmutable::today();

        if ($announcement->ends_at instanceof CarbonImmutable && $announcement->ends_at->isBefore($lastChartDay)) {
            $lastChartDay = $announcement->ends_at->startOfDay();
        }

        $chartDays = max(1, min(
            self::MAX_CHART_DAYS,
            (int) $announcement->starts_at->startOfDay()->diffInDays($lastChartDay) + 1,
        ));

        return [$lastChartDay->subDays($chartDays - 1), $chartDays];
    }

    /**
     * How many users are in the announcement's audience: every user, or those without two-factor authentication.
     */
    private function audienceCount(Announcement $announcement): int
    {
        return User::query()
            ->when(
                $announcement->audience === AnnouncementAudience::WithoutTwoFactor,
                fn (Builder $builder): Builder => $builder->whereNull('two_factor_confirmed_at'),
            )
            ->count();
    }

    /**
     * The closes of the announcement; each user closes it at most once.
     *
     * @return Builder<AnnouncementDismissal>
     */
    private function dismissalQuery(Announcement $announcement): Builder
    {
        return AnnouncementDismissal::query()->whereBelongsTo($announcement);
    }

    /**
     * The button clicks of the announcement; only the first click of each user is kept.
     *
     * @return Builder<AnnouncementClick>
     */
    private function clickQuery(Announcement $announcement): Builder
    {
        return AnnouncementClick::query()->whereBelongsTo($announcement);
    }
}
