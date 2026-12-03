<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Widgets;

use App\Modules\Admin\Filament\Concerns\BuildsDailyActivityCharts;
use App\Modules\Admin\Filament\Resources\Announcements\Concerns\DescribesAnnouncementPresentation;
use App\Modules\Announcement\Enums\AnnouncementAudience;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Models\Announcement;
use App\Support\Translation\TranslatedText;
use App\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Override;

class AnnouncementPerformanceOverview extends StatsOverviewWidget
{
    use BuildsDailyActivityCharts;
    use DescribesAnnouncementPresentation;

    /**
     * The most days the chart of closes covers, counted back from today or from the day the announcement ended.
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
        $lastChartDay = CarbonImmutable::today();

        if ($announcement->ends_at instanceof CarbonImmutable && $announcement->ends_at->isBefore($lastChartDay)) {
            $lastChartDay = $announcement->ends_at->startOfDay();
        }

        $chartDays = max(1, min(
            self::MAX_CHART_DAYS,
            (int) $announcement->starts_at->startOfDay()->diffInDays($lastChartDay) + 1,
        ));
        $startDate = $lastChartDay->subDays($chartDays - 1);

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

        $audienceCount = User::query()
            ->when(
                $announcement->audience === AnnouncementAudience::WithoutTwoFactor,
                fn (Builder $builder): Builder => $builder->whereNull('two_factor_confirmed_at'),
            )
            ->count();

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
     * The closes of the announcement; each user closes it at most once.
     */
    private function dismissalQuery(Announcement $announcement): QueryBuilder
    {
        return DB::table('announcement_dismissals')->where('announcement_id', $announcement->id);
    }
}
