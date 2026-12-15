<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Widgets;

use App\Modules\Admin\Data\DashboardBackupSummaryData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\BuildsDailyActivityCharts;
use App\Modules\Admin\Filament\Concerns\DrawsTrendLines;
use App\Modules\Admin\Filament\Concerns\ReadsAggregateCounts;
use App\Modules\Admin\Filament\Concerns\ReadsDashboardBackupSummary;
use App\Modules\Admin\Filament\Pages\Backups\BackupManagement;
use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Posts\PostResource;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Comment\Models\Comment;
use App\Modules\Post\Models\Post;
use App\Modules\User\Enums\AccountStatus;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Override;
use Throwable;

/**
 * The first row of the dashboard: one card per area the administrator can see, each with a link to its section.
 * Every card shows its number, a short line and a footer: the change against the seven days before, or a status.
 * Accounts, active users, posts and comments also draw a trend line of the last seven days.
 *
 * @phpstan-type IndicatorFooter array{text: string, tone: 'success'|'danger'|'warning'|'gray', icon: Heroicon|null}
 * @phpstan-type Indicator array{
 *     key: string,
 *     label: string,
 *     icon: Heroicon,
 *     value: string,
 *     caption: string,
 *     url: string|null,
 *     trend: list<float>|null,
 *     trendPoints: string|null,
 *     footer: IndicatorFooter,
 *     actionLabel: string|null,
 * }
 */
class KeyIndicatorsWidget extends Widget
{
    use BuildsDailyActivityCharts;
    use DrawsTrendLines;
    use ReadsAggregateCounts;
    use ReadsDashboardBackupSummary;

    private const int CHART_DAYS = 7;

    /**
     * The text classes of each footer tone, written out whole so the theme compiles them.
     *
     * @var array<'success'|'danger'|'warning'|'gray', array{text: string, dot: string}>
     */
    public const array TONE_CLASSES = [
        'success' => ['text' => 'text-success-600 dark:text-success-400', 'dot' => 'bg-success-500'],
        'danger' => ['text' => 'text-danger-600 dark:text-danger-400', 'dot' => 'bg-danger-500'],
        'warning' => ['text' => 'text-warning-600 dark:text-warning-400', 'dot' => 'bg-warning-500'],
        'gray' => ['text' => 'text-gray-500 dark:text-gray-400', 'dot' => 'bg-gray-400 dark:bg-gray-500'],
    ];

    #[Override]
    protected static ?int $sort = 1;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected string $view = 'admin::filament.widgets.key-indicators';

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
     * The cards the signed-in administrator may see, in dashboard order.
     *
     * @return list<Indicator>
     */
    public function getIndicators(): array
    {
        $authenticatedUser = auth('admin')->user();

        if (! $authenticatedUser instanceof User) {
            return [];
        }

        $startDate = CarbonImmutable::today()->subDays(self::CHART_DAYS - 1);
        $endDate = $startDate->addDays(self::CHART_DAYS);

        return array_values(array_filter([
            self::canSeeAccounts($authenticatedUser) ? $this->accountsIndicator($startDate, $endDate) : null,
            self::canSeeAny($authenticatedUser, User::class) ? $this->activeUsersIndicator($startDate, $endDate) : null,
            self::canSeeAny($authenticatedUser, Post::class)
                ? $this->weeklyContentIndicator(Post::query(), 'posts', Heroicon::OutlinedDocumentText, $startDate, $endDate)
                : null,
            self::canSeeAny($authenticatedUser, Comment::class)
                ? $this->weeklyContentIndicator(Comment::query(), 'comments', Heroicon::OutlinedChatBubbleLeftRight, $startDate, $endDate)
                : null,
            self::canSeeAny($authenticatedUser, Announcement::class) ? $this->announcementsIndicator() : null,
            $authenticatedUser->can(AdminPermission::AdminBackupsView->value) ? $this->latestBackupIndicator($authenticatedUser) : null,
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
     *
     * @return Indicator
     */
    private function accountsIndicator(CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $accountCounts = self::aggregateCounts(User::query()
            ->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN email_verified_at IS NOT NULL THEN 1 ELSE 0 END) as verified'), ['total', 'verified']);

        $trend = array_values($this->getDailyActivityChartData(User::query(), $startDate, $endDate, self::CHART_DAYS));
        $newAccounts = (int) array_sum($trend);

        return $this->indicator(
            key: 'accounts',
            icon: Heroicon::OutlinedUsers,
            value: $accountCounts['total'],
            caption: TranslatedText::of('admin/dashboard.key_indicators.accounts.caption', [
                'percent' => $this->percentage($accountCounts['verified'], $accountCounts['total']),
            ]),
            url: UserResource::canViewAny() ? UserResource::getUrl('index', panel: 'admin') : null,
            trend: $trend,
            footer: [
                'text' => trans_choice('admin/dashboard.key_indicators.accounts.new', $newAccounts),
                'tone' => 'gray',
                'icon' => Heroicon::OutlinedUserPlus,
            ],
        );
    }

    /**
     * The active accounts that signed in during the last days, by the day of their last sign-in, and how many
     * accounts are suspended.
     *
     * @return Indicator
     */
    private function activeUsersIndicator(CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $userCounts = self::aggregateCounts(User::query()
            ->toBase()
            ->selectRaw(
                'SUM(CASE WHEN status = ? AND last_login_at >= ? AND last_login_at < ? THEN 1 ELSE 0 END) as active',
                [AccountStatus::Active->value, $startDate, $endDate],
            )
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as suspended', [AccountStatus::Suspended->value]), ['active', 'suspended']);

        return $this->indicator(
            key: 'active_users',
            icon: Heroicon::OutlinedSignal,
            value: $userCounts['active'],
            caption: TranslatedText::of('admin/dashboard.key_indicators.active_users.caption'),
            url: UserResource::getUrl('index', panel: 'admin'),
            trend: array_values($this->getDailyActivityChartData(
                User::query()->where('status', AccountStatus::Active->value),
                $startDate,
                $endDate,
                self::CHART_DAYS,
                'last_login_at',
            )),
            footer: [
                'text' => trans_choice('admin/dashboard.key_indicators.active_users.suspended', $userCounts['suspended']),
                'tone' => $userCounts['suspended'] > 0 ? 'warning' : 'gray',
                'icon' => $userCounts['suspended'] > 0 ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle,
            ],
        );
    }

    /**
     * The rows created in the last days, per day, compared with the days before. Posts and comments both live in
     * the posts section, so the card links there when the administrator may list posts.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  'posts'|'comments'  $key
     * @return Indicator
     */
    private function weeklyContentIndicator(Builder $query, string $key, Heroicon $icon, CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $previousStartDate = $startDate->subDays(self::CHART_DAYS);

        $counts = self::aggregateCounts((clone $query)
            ->toBase()
            ->where('created_at', '>=', $previousStartDate)
            ->where('created_at', '<', $endDate)
            ->selectRaw('SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as current', [$startDate])
            ->selectRaw('SUM(CASE WHEN created_at < ? THEN 1 ELSE 0 END) as previous', [$startDate]), ['current', 'previous']);

        return $this->indicator(
            key: $key,
            icon: $icon,
            value: $counts['current'],
            caption: TranslatedText::of("admin/dashboard.key_indicators.{$key}.caption"),
            url: PostResource::canViewAny() ? PostResource::getUrl('index', panel: 'admin') : null,
            trend: array_values($this->getDailyActivityChartData($query, $startDate, $endDate, self::CHART_DAYS)),
            footer: $this->changeFooter($counts['current'], $counts['previous']),
        );
    }

    /**
     * The change of a count against the days before: green when it grows, red when it falls, gray when it stays or
     * when there is nothing to compare with.
     *
     * @return IndicatorFooter
     */
    private function changeFooter(int $current, int $previous): array
    {
        if ($previous === 0) {
            return [
                'text' => TranslatedText::of('admin/dashboard.key_indicators.no_previous'),
                'tone' => 'gray',
                'icon' => Heroicon::OutlinedMinus,
            ];
        }

        $change = ($current - $previous) / $previous * 100;

        if ($change === 0.0) {
            return [
                'text' => TranslatedText::of('admin/dashboard.key_indicators.no_change'),
                'tone' => 'gray',
                'icon' => Heroicon::OutlinedArrowsRightLeft,
            ];
        }

        $formattedChange = Number::percentage($change, locale: App::getLocale());

        return [
            'text' => ($change > 0 ? '+' : '').(\is_string($formattedChange) ? $formattedChange : '').' '
                .TranslatedText::of('admin/dashboard.key_indicators.vs_previous'),
            'tone' => $change > 0 ? 'success' : 'danger',
            'icon' => $change > 0 ? Heroicon::OutlinedArrowTrendingUp : Heroicon::OutlinedArrowTrendingDown,
        ];
    }

    /**
     * The approved announcements users see now.
     *
     * @return Indicator
     */
    private function announcementsIndicator(): array
    {
        $visibleCount = Announcement::query()->approved()->running()->count();

        return $this->indicator(
            key: 'announcements',
            icon: Heroicon::OutlinedMegaphone,
            value: $visibleCount,
            caption: TranslatedText::of('admin/dashboard.key_indicators.announcements.caption'),
            url: AnnouncementResource::getUrl('index', panel: 'admin'),
            trend: null,
            footer: [
                'text' => TranslatedText::of($visibleCount > 0
                    ? 'admin/dashboard.key_indicators.announcements.showing'
                    : 'admin/dashboard.key_indicators.announcements.none_showing'),
                'tone' => $visibleCount > 0 ? 'success' : 'gray',
                'icon' => null,
            ],
        );
    }

    /**
     * How long ago the latest backup was made and the state of the backups. When the backup storage fails, only this
     * card says so and the error is reported.
     *
     * @return Indicator
     */
    private function latestBackupIndicator(User $authenticatedUser): array
    {
        $backupsUrl = BackupManagement::getUrl(panel: 'admin');

        try {
            $dashboardBackupSummaryData = $this->backupSummary($authenticatedUser);
        } catch (Throwable $throwable) {
            report($throwable);

            return $this->indicator(
                key: 'backup',
                icon: Heroicon::OutlinedCircleStack,
                value: '—',
                caption: TranslatedText::of('admin/dashboard.key_indicators.backup.unavailable'),
                url: $backupsUrl,
                trend: null,
                footer: $this->backupStatusFooter('unavailable'),
            );
        }

        return $this->indicator(
            key: 'backup',
            icon: Heroicon::OutlinedCircleStack,
            value: $dashboardBackupSummaryData->latestCreatedAt === null
                ? TranslatedText::of('admin/dashboard.key_indicators.backup.never')
                : CarbonImmutable::parse($dashboardBackupSummaryData->latestCreatedAt)->diffForHumans(),
            caption: trans_choice('admin/dashboard.key_indicators.backup.caption', $dashboardBackupSummaryData->availableCount),
            url: $backupsUrl,
            trend: null,
            footer: $this->backupStatusFooter($this->backupStatus($dashboardBackupSummaryData)),
        );
    }

    /**
     * The state of the backups, worst first: none stored, then an unhealthy destination or unavailable backups,
     * then a latest backup older than `STALE_BACKUP_HOURS` hours.
     *
     * @return 'none'|'needs_attention'|'stale'|'healthy'
     */
    private function backupStatus(DashboardBackupSummaryData $dashboardBackupSummaryData): string
    {
        if ($dashboardBackupSummaryData->totalCount === 0 || $dashboardBackupSummaryData->availableCount === 0) {
            return 'none';
        }

        if (! $dashboardBackupSummaryData->healthy || $dashboardBackupSummaryData->availableCount < $dashboardBackupSummaryData->totalCount) {
            return 'needs_attention';
        }

        if (
            $dashboardBackupSummaryData->latestCreatedAt === null
            || CarbonImmutable::parse($dashboardBackupSummaryData->latestCreatedAt)
                ->lessThan(CarbonImmutable::now()->subHours(self::STALE_BACKUP_HOURS))
        ) {
            return 'stale';
        }

        return 'healthy';
    }

    /**
     * @param  'none'|'needs_attention'|'stale'|'healthy'|'unavailable'  $status
     * @return IndicatorFooter
     */
    private function backupStatusFooter(string $status): array
    {
        return [
            'text' => TranslatedText::of("admin/dashboard.key_indicators.backup.status.{$status}"),
            'tone' => match ($status) {
                'healthy' => 'success',
                'stale', 'needs_attention' => 'warning',
                'none', 'unavailable' => 'danger',
            },
            'icon' => null,
        ];
    }

    /**
     * One card, with its number in the current language and the points of its trend line.
     *
     * @param  list<float>|null  $trend
     * @param  IndicatorFooter  $footer
     * @return Indicator
     */
    private function indicator(string $key, Heroicon $icon, int|string $value, string $caption, ?string $url, ?array $trend, array $footer): array
    {
        return [
            'key' => $key,
            'label' => TranslatedText::of("admin/dashboard.key_indicators.{$key}.title"),
            'icon' => $icon,
            'value' => \is_int($value) ? (string) Number::format($value, locale: App::getLocale()) : $value,
            'caption' => $caption,
            'url' => $url,
            'trend' => $trend,
            'trendPoints' => $trend === null ? null : self::trendPoints($trend),
            'footer' => $footer,
            'actionLabel' => $key === 'backup' ? TranslatedText::of('admin/dashboard.key_indicators.backup.action') : null,
        ];
    }

    /**
     * The share in the current language; 0 % when there is nothing to share.
     */
    private function percentage(int $part, int $total): string
    {
        $percentage = Number::percentage($total === 0 ? 0 : $part / $total * 100, locale: App::getLocale());

        return \is_string($percentage) ? $percentage : '';
    }
}
