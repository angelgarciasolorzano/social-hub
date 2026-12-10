<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Widgets;

use App\Modules\Admin\Filament\Concerns\BuildsDailyActivityCharts;
use App\Modules\Admin\Filament\Concerns\FillsDashboardRows;
use App\Modules\Admin\Filament\Concerns\ReadsAggregateCounts;
use App\Modules\Friendship\Enums\FriendshipStatus;
use App\Modules\Friendship\Models\Friendship;
use App\Support\Translation\TranslatedText;
use App\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Override;

/**
 * How people are connecting: the accepted friendships, the requests waiting for an answer and the friendships
 * accepted in the last 30 days, one row each with its icon and total, the first two with a 30-day trend line.
 */
class FriendshipsOverviewWidget extends Widget
{
    use BuildsDailyActivityCharts;
    use FillsDashboardRows;
    use ReadsAggregateCounts;

    private const int CHART_DAYS = 30;

    /**
     * The width and the height of the trend line's drawing area.
     */
    private const int TREND_WIDTH = 100;

    private const int TREND_HEIGHT = 32;

    /**
     * The tile and line classes of each metric's color, written out whole so the theme compiles them.
     *
     * @var array<string, array{tile: string, line: string}>
     */
    private const array COLOR_CLASSES = [
        'success' => [
            'tile' => 'bg-success-50 text-success-600 dark:bg-success-400/10 dark:text-success-400',
            'line' => 'text-success-500 dark:text-success-400',
        ],
        'warning' => [
            'tile' => 'bg-warning-50 text-warning-600 dark:bg-warning-400/10 dark:text-warning-400',
            'line' => 'text-warning-500 dark:text-warning-400',
        ],
        'primary' => [
            'tile' => 'bg-primary-50 text-primary-600 dark:bg-primary-400/10 dark:text-primary-400',
            'line' => 'text-primary-500 dark:text-primary-400',
        ],
    ];

    #[Override]
    protected string $view = 'admin::filament.widgets.friendships-overview';

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && Gate::forUser($authenticatedUser)->allows('viewAny', Friendship::class);
    }

    /**
     * The three metrics, in the order of the block: the accepted friendships and the pending requests, each with
     * the points of its trend line, and the friendships accepted in the last 30 days.
     *
     * @return list<array{
     *     key: string,
     *     label: string,
     *     hint: string,
     *     value: int,
     *     formattedValue: string,
     *     icon: Heroicon,
     *     tileClasses: string,
     *     lineClasses: string,
     *     trend: list<float>|null,
     *     trendPoints: string|null,
     * }>
     */
    public function getMetrics(): array
    {
        $startDate = CarbonImmutable::today()->subDays(self::CHART_DAYS - 1);
        $endDate = $startDate->addDays(self::CHART_DAYS);
        $totals = $this->getTotals($startDate, $endDate);

        return [
            $this->metric('accepted', $totals['accepted'], Heroicon::OutlinedUserGroup, 'success', array_values(
                $this->getDailyActivityChartData(Friendship::query()->accepted(), $startDate, $endDate, self::CHART_DAYS, 'accepted_at'),
            )),
            $this->metric('pending', $totals['pending'], Heroicon::OutlinedEnvelope, 'warning', array_values(
                $this->getDailyActivityChartData(Friendship::query()->pending(), $startDate, $endDate, self::CHART_DAYS),
            )),
            $this->metric('new', $totals['new'], Heroicon::OutlinedSparkles, 'primary', null),
        ];
    }

    /**
     * The points of a trend line through the given daily counts, oldest on the left, scaled to the drawing area.
     * Counts that are all zero draw a flat line along the bottom.
     *
     * @param  list<float>  $dailyCounts
     */
    public static function trendPoints(array $dailyCounts): string
    {
        $lastIndex = max(\count($dailyCounts) - 1, 1);
        $highestCount = max([...$dailyCounts, 0.0]);
        $drawableHeight = self::TREND_HEIGHT - 2;

        return implode(' ', array_map(
            static function (int $index, float $count) use ($lastIndex, $highestCount, $drawableHeight): string {
                $x = $index / $lastIndex * self::TREND_WIDTH;
                $y = self::TREND_HEIGHT - 1 - ($highestCount > 0 ? $count / $highestCount * $drawableHeight : 0);

                return round($x, 2).','.round($y, 2);
            },
            array_keys($dailyCounts),
            $dailyCounts,
        ));
    }

    public function getTrendViewBox(): string
    {
        return '0 0 '.self::TREND_WIDTH.' '.self::TREND_HEIGHT;
    }

    /**
     * @param  'success'|'warning'|'primary'  $color
     * @param  list<float>|null  $trend
     * @return array{
     *     key: string,
     *     label: string,
     *     hint: string,
     *     value: int,
     *     formattedValue: string,
     *     icon: Heroicon,
     *     tileClasses: string,
     *     lineClasses: string,
     *     trend: list<float>|null,
     *     trendPoints: string|null,
     * }
     */
    private function metric(string $key, int $value, Heroicon $icon, string $color, ?array $trend): array
    {
        return [
            'key' => $key,
            'label' => TranslatedText::of("admin/dashboard.friendships_overview.{$key}.label"),
            'hint' => TranslatedText::of("admin/dashboard.friendships_overview.{$key}.hint"),
            'value' => $value,
            'formattedValue' => (string) Number::format($value, locale: App::getLocale()),
            'icon' => $icon,
            'tileClasses' => self::COLOR_CLASSES[$color]['tile'],
            'lineClasses' => self::COLOR_CLASSES[$color]['line'],
            'trend' => $trend,
            'trendPoints' => $trend === null ? null : self::trendPoints($trend),
        ];
    }

    /**
     * The accepted and pending totals and the friendships accepted in the chart range, in one query.
     *
     * @return array{accepted: int, pending: int, new: int}
     */
    private function getTotals(CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $counts = self::aggregateCounts(Friendship::query()
            ->toBase()
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as accepted', [FriendshipStatus::Accepted->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending', [FriendshipStatus::Pending->value])
            ->selectRaw(
                'SUM(CASE WHEN status = ? AND accepted_at >= ? AND accepted_at < ? THEN 1 ELSE 0 END) as new',
                [FriendshipStatus::Accepted->value, $startDate, $endDate],
            ), ['accepted', 'pending', 'new']);

        return [
            'accepted' => $counts['accepted'],
            'pending' => $counts['pending'],
            'new' => $counts['new'],
        ];
    }
}
