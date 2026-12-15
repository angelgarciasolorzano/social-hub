<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Widgets;

use App\Modules\Admin\Filament\Concerns\BuildsChartDateRanges;
use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Comment\Models\Comment;
use App\Modules\Like\Models\Like;
use App\Modules\Post\Models\Post;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Override;

/**
 * The posts, comments and likes created over the selected period. Posts and likes need `viewAny` on `Post`, and
 * comments `viewAny` on `Comment`: a dataset the administrator may not see is neither queried nor shown.
 */
class ContentActivityChart extends ChartWidget
{
    use BuildsChartDateRanges;
    use HasDashboardHeadingIcon;

    /**
     * The line color of each dataset.
     */
    private const array DATASET_COLORS = [
        'posts' => '#f59e0b',
        'comments' => '#0ea5e9',
        'likes' => '#f43f5e',
    ];

    #[Override]
    public ?string $filter = self::FILTER_30_DAYS;

    #[Override]
    protected static ?int $sort = 2;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected ?string $maxHeight = '320px';

    #[Override]
    protected ?string $pollingInterval = null;

    #[Override]
    public function getHeading(): HtmlString
    {
        return self::dashboardHeading(
            TranslatedText::of('admin/dashboard.content_activity_chart.heading'),
            Heroicon::OutlinedPresentationChartLine,
        );
    }

    #[Override]
    public function getDescription(): string
    {
        return TranslatedText::of('admin/dashboard.content_activity_chart.description');
    }

    #[Override]
    public function getEmptyStateHeading(): string
    {
        return TranslatedText::of('admin/dashboard.content_activity_chart.empty_heading');
    }

    #[Override]
    public function getEmptyStateDescription(): string
    {
        return TranslatedText::of('admin/dashboard.content_activity_chart.empty_description');
    }

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && (self::canSeeAny($authenticatedUser, Post::class) || self::canSeeAny($authenticatedUser, Comment::class));
    }

    /**
     * @return array{}|array{datasets: list<array{label: string, data: list<int>, borderColor: string, backgroundColor: string}>, labels: list<string>}
     */
    #[Override]
    protected function getData(): array
    {
        $authenticatedUser = auth('admin')->user();

        if (! $authenticatedUser instanceof User) {
            return [];
        }

        $range = $this->chartRange($this->filter);
        $buckets = $this->chartBuckets($range['start'], $range['end'], $range['granularity']);
        $canSeePosts = self::canSeeAny($authenticatedUser, Post::class);

        $datasets = array_values(array_filter([
            $canSeePosts ? $this->dataset('posts', Post::query(), $range, $buckets) : null,
            self::canSeeAny($authenticatedUser, Comment::class) ? $this->dataset('comments', Comment::query(), $range, $buckets) : null,
            $canSeePosts ? $this->dataset('likes', Like::query(), $range, $buckets) : null,
        ]));

        if (array_sum(array_map(static fn (array $dataset): int => array_sum($dataset['data']), $datasets)) === 0) {
            return [];
        }

        return [
            'datasets' => $datasets,
            'labels' => array_column($buckets, 'label'),
        ];
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function getFilters(): array
    {
        return $this->chartFilters();
    }

    #[Override]
    protected function getType(): string
    {
        return 'line';
    }

    /**
     * @param  class-string<Model>  $model
     */
    private static function canSeeAny(User $authenticatedUser, string $model): bool
    {
        return Gate::forUser($authenticatedUser)->allows('viewAny', $model);
    }

    /**
     * The rows of the query created in each bucket of the period, in one grouped query.
     *
     * @template TModel of Model
     *
     * @param  'posts'|'comments'|'likes'  $key
     * @param  Builder<TModel>  $query
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, granularity: 'daily'|'weekly'|'monthly'}  $range
     * @param  list<array{key: string, label: string}>  $buckets
     * @return array{label: string, data: list<int>, borderColor: string, backgroundColor: string}
     */
    private function dataset(string $key, Builder $query, array $range, array $buckets): array
    {
        $countsByDate = $query
            ->toBase()
            ->whereBetween('created_at', [$range['start'], $range['end']], 'and')
            ->selectRaw('DATE(created_at) as activity_date, COUNT(*) as total')
            ->groupBy('activity_date')
            ->pluck('total', 'activity_date');

        return [
            'label' => TranslatedText::of("admin/dashboard.content_activity_chart.datasets.{$key}"),
            'data' => $this->bucketCounts($countsByDate, $range['granularity'], $buckets),
            'borderColor' => self::DATASET_COLORS[$key],
            'backgroundColor' => self::DATASET_COLORS[$key],
        ];
    }
}
