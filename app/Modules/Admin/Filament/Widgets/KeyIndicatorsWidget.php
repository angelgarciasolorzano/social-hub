<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Widgets;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\BuildsDailyActivityCharts;
use App\Modules\Admin\Filament\Concerns\ReadsAggregateCounts;
use App\Modules\Admin\Filament\Concerns\ReadsDashboardBackupSummary;
use App\Modules\Admin\Filament\Pages\Backups\BackupManagement;
use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Posts\PostResource;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Comment\Models\Comment;
use App\Modules\Post\Models\Post;
use App\Support\Translation\TranslatedText;
use App\User\Enums\AccountStatus;
use App\User\Models\User;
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
use Throwable;

/**
 * The first row of the dashboard: one card per area the administrator can see, each with a link to its section.
 * Accounts, active users, posts and comments carry a chart of the last seven days; posts and comments also compare
 * those days with the seven before.
 */
class KeyIndicatorsWidget extends StatsOverviewWidget
{
    use BuildsDailyActivityCharts;
    use ReadsAggregateCounts;
    use ReadsDashboardBackupSummary;

    private const int CHART_DAYS = 7;

    #[Override]
    protected static ?int $sort = 1;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected ?string $pollingInterval = null;

    #[Override]
    protected function getHeading(): string
    {
        return TranslatedText::of('admin/dashboard.key_indicators.heading');
    }

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && (
                self::canSeeAccounts($authenticatedUser)
                || self::canSeeAny($authenticatedUser, User::class)
                || self::canSeeAny($authenticatedUser, Post::class)
                || self::canSeeAny($authenticatedUser, Comment::class)
                || self::canSeeAny($authenticatedUser, Announcement::class)
                || $authenticatedUser->can(AdminPermission::AdminBackupsView->value)
            );
    }

    /**
     * @return array<Stat>
     */
    #[Override]
    protected function getStats(): array
    {
        $authenticatedUser = auth('admin')->user();

        if (! $authenticatedUser instanceof User) {
            return [];
        }

        $startDate = CarbonImmutable::today()->subDays(self::CHART_DAYS - 1);
        $endDate = $startDate->addDays(self::CHART_DAYS);

        return array_values(array_filter([
            self::canSeeAccounts($authenticatedUser) ? $this->accountsStat($startDate, $endDate) : null,
            self::canSeeAny($authenticatedUser, User::class) ? $this->activeUsersStat($startDate, $endDate) : null,
            self::canSeeAny($authenticatedUser, Post::class)
                ? $this->weeklyContentStat(Post::query(), 'posts', $startDate, $endDate)->icon(Heroicon::OutlinedDocumentText)->color('primary')
                : null,
            self::canSeeAny($authenticatedUser, Comment::class)
                ? $this->weeklyContentStat(Comment::query(), 'comments', $startDate, $endDate)->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('info')
                : null,
            self::canSeeAny($authenticatedUser, Announcement::class) ? $this->visibleAnnouncementsStat() : null,
            $authenticatedUser->can(AdminPermission::AdminBackupsView->value) ? $this->latestBackupStat($authenticatedUser) : null,
        ]));
    }

    /**
     * The accounts card is a dashboard piece: the dashboard permission shows it, as does reading users.
     */
    private static function canSeeAccounts(User $authenticatedUser): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminDashboardView->value)
            || self::canSeeAny($authenticatedUser, User::class);
    }

    /**
     * @param  class-string<Model>  $model
     */
    private static function canSeeAny(User $authenticatedUser, string $model): bool
    {
        return Gate::forUser($authenticatedUser)->allows('viewAny', $model);
    }

    /**
     * Every account and the share with a verified email address, with the registrations of the last days.
     */
    private function accountsStat(CarbonImmutable $startDate, CarbonImmutable $endDate): Stat
    {
        $accountCounts = self::aggregateCounts(User::query()
            ->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN email_verified_at IS NOT NULL THEN 1 ELSE 0 END) as verified'), ['total', 'verified']);

        return Stat::make(
            TranslatedText::of('admin/dashboard.key_indicators.accounts.label'),
            trans_choice('admin/dashboard.key_indicators.accounts.value', $accountCounts['total'], [
                'percent' => $this->percentage($accountCounts['verified'], $accountCounts['total']),
            ]),
        )
            ->icon(Heroicon::OutlinedUsers)
            ->chart($this->getDailyActivityChartData(User::query(), $startDate, $endDate, self::CHART_DAYS))
            ->color('primary')
            ->url(UserResource::canViewAny() ? UserResource::getUrl('index', panel: 'admin') : null);
    }

    /**
     * The active accounts that signed in during the last days, by the day of their last sign-in, and how many
     * accounts are suspended.
     */
    private function activeUsersStat(CarbonImmutable $startDate, CarbonImmutable $endDate): Stat
    {
        $userCounts = self::aggregateCounts(User::query()
            ->toBase()
            ->selectRaw(
                'SUM(CASE WHEN status = ? AND last_login_at >= ? AND last_login_at < ? THEN 1 ELSE 0 END) as active',
                [AccountStatus::Active->value, $startDate, $endDate],
            )
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as suspended', [AccountStatus::Suspended->value]), ['active', 'suspended']);

        return Stat::make(TranslatedText::of('admin/dashboard.key_indicators.active_users.label'), $userCounts['active'])
            ->icon(Heroicon::OutlinedSignal)
            ->description(trans_choice('admin/dashboard.key_indicators.active_users.description', $userCounts['suspended']))
            ->chart($this->getDailyActivityChartData(
                User::query()->where('status', AccountStatus::Active->value),
                $startDate,
                $endDate,
                self::CHART_DAYS,
                'last_login_at',
            ))
            ->color('success')
            ->url(UserResource::getUrl('index', panel: 'admin'));
    }

    /**
     * The rows created in the last days, per day, compared with the days before. Posts and comments both live in
     * the posts section, so the card links there when the administrator may list posts.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  'posts'|'comments'  $key
     */
    private function weeklyContentStat(Builder $query, string $key, CarbonImmutable $startDate, CarbonImmutable $endDate): Stat
    {
        $previousStartDate = $startDate->subDays(self::CHART_DAYS);

        $counts = self::aggregateCounts((clone $query)
            ->toBase()
            ->where('created_at', '>=', $previousStartDate)
            ->where('created_at', '<', $endDate)
            ->selectRaw('SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as current', [$startDate])
            ->selectRaw('SUM(CASE WHEN created_at < ? THEN 1 ELSE 0 END) as previous', [$startDate]), ['current', 'previous']);

        $stat = Stat::make(TranslatedText::of("admin/dashboard.key_indicators.{$key}.label"), $counts['current'])
            ->chart($this->getDailyActivityChartData($query, $startDate, $endDate, self::CHART_DAYS))
            ->url(PostResource::canViewAny() ? PostResource::getUrl('index', panel: 'admin') : null);

        if ($counts['previous'] === 0) {
            return $stat->description(TranslatedText::of('admin/dashboard.key_indicators.no_previous_activity'));
        }

        $change = ($counts['current'] - $counts['previous']) / $counts['previous'] * 100;
        $formattedChange = Number::percentage($change, locale: App::getLocale());

        return $stat
            ->description(TranslatedText::of('admin/dashboard.key_indicators.change', [
                'change' => ($change > 0 ? '+' : '').(\is_string($formattedChange) ? $formattedChange : ''),
            ]))
            ->descriptionIcon(match (true) {
                $change > 0 => Heroicon::ArrowTrendingUp,
                $change < 0 => Heroicon::ArrowTrendingDown,
                default => Heroicon::ArrowsRightLeft,
            });
    }

    /**
     * The approved announcements users see now.
     */
    private function visibleAnnouncementsStat(): Stat
    {
        return Stat::make(
            TranslatedText::of('admin/dashboard.key_indicators.announcements.label'),
            Announcement::query()->approved()->running()->count(),
        )
            ->icon(Heroicon::OutlinedMegaphone)
            ->description(TranslatedText::of('admin/dashboard.key_indicators.announcements.description'))
            ->descriptionIcon(Heroicon::OutlinedEye)
            ->color('warning')
            ->url(AnnouncementResource::getUrl('index', panel: 'admin'));
    }

    /**
     * How long ago the latest backup was made. When the backup storage fails, only this card says so.
     */
    private function latestBackupStat(User $authenticatedUser): Stat
    {
        $label = TranslatedText::of('admin/dashboard.key_indicators.backup.label');
        $backupsUrl = BackupManagement::getUrl(panel: 'admin');

        try {
            $dashboardBackupSummaryData = $this->backupSummary($authenticatedUser);
        } catch (Throwable $throwable) {
            report($throwable);

            return Stat::make($label, TranslatedText::of('admin/common.unavailable'))
                ->icon(Heroicon::OutlinedCircleStack)
                ->description(TranslatedText::of('admin/dashboard.key_indicators.backup.unavailable'))
                ->color('warning')
                ->url($backupsUrl);
        }

        return Stat::make($label, $this->formatLatestBackupAge($dashboardBackupSummaryData))
            ->icon(Heroicon::OutlinedCircleStack)
            ->description($this->formatBackupDescription($dashboardBackupSummaryData))
            ->color($this->backupSummaryColor($dashboardBackupSummaryData))
            ->url($backupsUrl);
    }

    /**
     * The share in the current language, or an empty text when there is nothing to share.
     */
    private function percentage(int $part, int $total): string
    {
        if ($total === 0) {
            return '';
        }

        $percentage = Number::percentage($part / $total * 100, locale: App::getLocale());

        return \is_string($percentage) ? $percentage : '';
    }
}
