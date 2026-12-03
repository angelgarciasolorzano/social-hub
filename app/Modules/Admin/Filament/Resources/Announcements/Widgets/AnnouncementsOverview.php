<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Announcements\Widgets;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\BuildsDailyActivityCharts;
use App\Modules\Announcement\Enums\AnnouncementDisplay;
use App\Modules\Announcement\Enums\AnnouncementReviewAction;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementReview;
use App\Support\Translation\TranslatedText;
use App\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Override;

class AnnouncementsOverview extends StatsOverviewWidget
{
    use BuildsDailyActivityCharts;

    /**
     * How long an announcement may wait for review before the stat turns into a warning.
     */
    public const int REVIEW_WAIT_WARNING_DAYS = 2;

    /**
     * How far ahead the stat of announcements about to start looks.
     */
    public const int STARTING_SOON_DAYS = 7;

    private const int DISMISSAL_CHART_DAYS = 7;

    #[Override]
    protected ?string $pollingInterval = null;

    #[Override]
    protected function getHeading(): string
    {
        return TranslatedText::of('admin/announcements.widgets.overview.heading');
    }

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && Gate::forUser($authenticatedUser)->allows('viewAny', Announcement::class);
    }

    /**
     * @return array<Stat>
     */
    #[Override]
    protected function getStats(): array
    {
        return array_values(array_filter([
            $this->visibleNowStat(),
            $this->canReviewAnnouncements() ? $this->pendingReviewStat() : null,
            $this->startingSoonStat(),
            $this->dismissalsStat(),
        ]));
    }

    /**
     * The approved announcements users see now, broken down by how they are shown.
     */
    private function visibleNowStat(): Stat
    {
        /** @var array<string, int> $countsByDisplay */
        $countsByDisplay = Announcement::query()
            ->approved()
            ->running()
            ->toBase()
            ->selectRaw('display, COUNT(*) as aggregate')
            ->groupBy('display')
            ->pluck('aggregate', 'display')
            ->map(fn (mixed $count): int => is_numeric($count) ? (int) $count : 0)
            ->all();

        $breakdown = collect(AnnouncementDisplay::cases())
            ->filter(fn (AnnouncementDisplay $announcementDisplay): bool => ($countsByDisplay[$announcementDisplay->value] ?? 0) > 0)
            ->map(fn (AnnouncementDisplay $announcementDisplay): string => $announcementDisplay->label().': '.$countsByDisplay[$announcementDisplay->value])
            ->implode(' · ');

        return Stat::make(TranslatedText::of('admin/announcements.widgets.overview.visible_now'), array_sum($countsByDisplay))
            ->description($breakdown !== '' ? $breakdown : TranslatedText::of('admin/announcements.widgets.overview.visible_now_empty'))
            ->descriptionIcon(Heroicon::OutlinedEye)
            ->color('success');
    }

    /**
     * The announcements waiting for review and how long the oldest one has waited since it was last submitted.
     */
    private function pendingReviewStat(): Stat
    {
        $pendingCount = Announcement::query()
            ->where('status', AnnouncementStatus::InReview->value)
            ->count();

        $oldestSubmission = AnnouncementReview::query()
            ->whereIn('action', [AnnouncementReviewAction::Submitted->value, AnnouncementReviewAction::Resubmitted->value])
            ->whereIn('announcement_id', Announcement::query()->where('status', AnnouncementStatus::InReview->value)->select('id'))
            ->toBase()
            ->groupBy('announcement_id')
            ->selectRaw('MAX(created_at) as submitted_at')
            ->pluck('submitted_at')
            ->filter(fn (mixed $submittedAt): bool => \is_string($submittedAt))
            ->min();

        $oldestSubmittedAt = \is_string($oldestSubmission) ? CarbonImmutable::parse($oldestSubmission) : null;
        $isOverdue = $oldestSubmittedAt instanceof CarbonImmutable
            && $oldestSubmittedAt->lessThanOrEqualTo(CarbonImmutable::now()->subDays(self::REVIEW_WAIT_WARNING_DAYS));

        return Stat::make(TranslatedText::of('admin/announcements.widgets.overview.pending_review'), $pendingCount)
            ->description(match (true) {
                $pendingCount === 0 => TranslatedText::of('admin/announcements.widgets.overview.pending_review_empty'),
                $oldestSubmittedAt instanceof CarbonImmutable => TranslatedText::of('admin/announcements.widgets.overview.pending_review_oldest', [
                    'time' => $oldestSubmittedAt->diffForHumans(syntax: CarbonImmutable::DIFF_ABSOLUTE),
                ]),
                default => TranslatedText::of('admin/announcements.widgets.overview.pending_review_description'),
            })
            ->descriptionIcon(Heroicon::OutlinedClock)
            ->color($isOverdue ? 'warning' : 'gray');
    }

    /**
     * The approved announcements that start in the coming days, naming the next one.
     */
    private function startingSoonStat(): Stat
    {
        $startingSoonQuery = Announcement::query()
            ->approved()
            ->scheduled()
            ->where('starts_at', '<=', CarbonImmutable::now()->addDays(self::STARTING_SOON_DAYS));

        $nextAnnouncement = (clone $startingSoonQuery)->oldest('starts_at')->first();

        return Stat::make(TranslatedText::of('admin/announcements.widgets.overview.starting_soon'), $startingSoonQuery->count())
            ->description($nextAnnouncement instanceof Announcement
                ? TranslatedText::of('admin/announcements.widgets.overview.starting_soon_next', [
                    'title' => $nextAnnouncement->title,
                    'time' => $nextAnnouncement->starts_at->diffForHumans(),
                ])
                : TranslatedText::of('admin/announcements.widgets.overview.starting_soon_empty', ['days' => self::STARTING_SOON_DAYS]))
            ->descriptionIcon(Heroicon::OutlinedCalendarDays)
            ->color('info');
    }

    /**
     * How many times signed-in users closed an announcement in the last days, per day, naming the most closed one.
     * Guests close announcements in their browser only, so they do not count.
     */
    private function dismissalsStat(): Stat
    {
        $startDate = CarbonImmutable::today()->subDays(self::DISMISSAL_CHART_DAYS - 1);
        $endDate = $startDate->addDays(self::DISMISSAL_CHART_DAYS);

        $builder = DB::table('announcement_dismissals')
            ->where('created_at', '>=', $startDate)
            ->where('created_at', '<', $endDate);

        $mostClosedAnnouncementId = (clone $builder)
            ->groupBy('announcement_id')
            ->orderByRaw('COUNT(*) DESC')
            ->orderByDesc('announcement_id')
            ->value('announcement_id');

        $mostClosedAnnouncement = is_numeric($mostClosedAnnouncementId)
            ? Announcement::query()->find((int) $mostClosedAnnouncementId)
            : null;

        return Stat::make(TranslatedText::of('admin/announcements.widgets.overview.dismissals'), $builder->count())
            ->description($mostClosedAnnouncement instanceof Announcement
                ? TranslatedText::of('admin/announcements.widgets.overview.dismissals_most_closed', ['title' => $mostClosedAnnouncement->title])
                : TranslatedText::of('admin/announcements.widgets.overview.dismissals_empty'))
            ->chart($this->getDailyActivityChartData(DB::table('announcement_dismissals'), $startDate, $endDate, self::DISMISSAL_CHART_DAYS))
            ->color('gray');
    }

    private function canReviewAnnouncements(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminAnnouncementsReview->value);
    }
}
