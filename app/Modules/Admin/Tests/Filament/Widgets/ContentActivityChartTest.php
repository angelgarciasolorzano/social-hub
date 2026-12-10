<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Widgets\ContentActivityChart;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Comment\Database\Factories\CommentFactory;
use App\Modules\Like\Database\Factories\LikeFactory;
use App\Modules\Post\Database\Factories\PostFactory;
use App\Modules\Post\Models\Post;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

function actingAsContentChartAdministrator(TestCase $testCase, AdminPermission ...$adminPermissions): void
{
    $user = createUser();
    $user->assignRole(AdminRole::Admin->value);

    if ($adminPermissions !== []) {
        $user->givePermissionTo(array_map(
            static fn (AdminPermission $adminPermission): string => $adminPermission->value,
            $adminPermissions,
        ));
    }

    $testCase->actingAs($user, 'admin');
}

/**
 * The datasets (label and counts) and the labels of the chart for the given filter.
 *
 * @return array{datasets: array<string, list<int>>, labels: list<string>}|array{}
 */
function contentChartData(string $filter): array
{
    $component = Livewire::test(ContentActivityChart::class, ['filter' => $filter])->instance();

    throw_unless($component instanceof ContentActivityChart, LogicException::class, 'The content chart must be mounted.');

    $chartData = new ReflectionMethod(ChartWidget::class, 'getCachedData')->invoke($component);

    throw_unless(is_array($chartData), LogicException::class, 'The content chart must return its data.');

    if ($chartData === []) {
        return [];
    }

    $datasets = [];

    foreach (is_array($chartData['datasets'] ?? null) ? $chartData['datasets'] : [] as $dataset) {
        throw_unless(
            is_array($dataset) && is_string($dataset['label'] ?? null) && is_array($dataset['data'] ?? null),
            LogicException::class,
            'Every dataset must have a label and its counts.',
        );

        /** @var list<int> $counts */
        $counts = $dataset['data'];
        $datasets[$dataset['label']] = $counts;
    }

    /** @var list<string> $labels */
    $labels = $chartData['labels'] ?? [];

    return ['datasets' => $datasets, 'labels' => $labels];
}

/**
 * A post written long before the chart periods, for comments and likes that must not count it.
 */
function oldContentChartPost(): Post
{
    return PostFactory::new()->createOne(['created_at' => '2024-01-01 00:00:00']);
}

function createContentChartComment(Post $post, string $createdAt): void
{
    CommentFactory::new()->for($post, 'commentable')->createOne(['created_at' => $createdAt]);
}

function createContentChartLike(Post $post, string $createdAt): void
{
    LikeFactory::new()->createOne([
        'likeable_id' => $post->id,
        'likeable_type' => Post::MORPH_NAME,
        'created_at' => $createdAt,
    ]);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));

    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('counts the posts, comments and likes of each day of the last seven days', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsContentChartAdministrator($testCase, AdminPermission::AdminPostsViewAny, AdminPermission::AdminPostsView);
    $oldPost = oldContentChartPost();

    PostFactory::new()->createOne(['created_at' => '2026-06-08 23:59:59']);
    PostFactory::new()->createOne(['created_at' => '2026-06-09 00:00:00']);
    PostFactory::new()->createOne(['created_at' => '2026-06-15 10:00:00']);
    createContentChartComment($oldPost, '2026-06-12 10:00:00');
    createContentChartLike($oldPost, '2026-06-15 09:00:00');
    createContentChartLike($oldPost, '2026-06-15 11:00:00');

    expect(contentChartData('7_days'))->toBe([
        'datasets' => [
            'Posts' => [1, 0, 0, 0, 0, 0, 1],
            'Comments' => [0, 0, 0, 1, 0, 0, 0],
            'Likes' => [0, 0, 0, 0, 0, 0, 2],
        ],
        'labels' => ['Jun 9', 'Jun 10', 'Jun 11', 'Jun 12', 'Jun 13', 'Jun 14', 'Jun 15'],
    ]);
});

it('groups the content by week for 90 days and by month for 12 months', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsContentChartAdministrator($testCase, AdminPermission::AdminPostsViewAny);

    PostFactory::new()->createOne(['created_at' => '2026-06-08 10:00:00']);
    PostFactory::new()->createOne(['created_at' => '2026-06-14 10:00:00']);
    PostFactory::new()->createOne(['created_at' => '2025-07-01 10:00:00']);

    $weeklyPosts = contentChartData('90_days')['datasets']['Posts'] ?? [];
    $monthlyPosts = contentChartData('12_months')['datasets']['Posts'] ?? [];

    expect($weeklyPosts)->toHaveCount(14)
        ->and(array_slice($weeklyPosts, -2))->toBe([2, 0])
        ->and($monthlyPosts)->toHaveCount(12)
        ->and($monthlyPosts[0])->toBe(1)
        ->and($monthlyPosts[11])->toBe(2);
});

it('neither queries nor shows the comments to an administrator who may not see them', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsContentChartAdministrator($testCase, AdminPermission::AdminPostsViewAny);
    PostFactory::new()->createOne(['created_at' => '2026-06-12 10:00:00']);

    $queries = [];
    DB::listen(static function (QueryExecuted $queryExecuted) use (&$queries): void {
        $queries[] = strtolower($queryExecuted->sql);
    });

    expect(array_keys(contentChartData('7_days')['datasets'] ?? []))->toBe(['Posts', 'Likes'])
        ->and(array_filter($queries, static fn (string $query): bool => str_contains($query, 'from `comments`')))->toBeEmpty();
});

it('shows only the comments to an administrator who may see comments but not list posts', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsContentChartAdministrator($testCase, AdminPermission::AdminPostsView);
    createContentChartComment(oldContentChartPost(), '2026-06-12 10:00:00');

    expect(array_keys(contentChartData('7_days')['datasets'] ?? []))->toBe(['Comments']);
});

it('shows the empty state when nothing was created in the period', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsContentChartAdministrator($testCase, AdminPermission::AdminPostsViewAny, AdminPermission::AdminPostsView);
    oldContentChartPost();

    expect(contentChartData('30_days'))
        ->toBeEmpty();

    Livewire::test(ContentActivityChart::class)
        ->assertSeeText('No content activity yet')
        ->assertSeeText('There are no posts, comments or likes in this period.');
});

it('forbids the chart to an administrator who may see no content', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsContentChartAdministrator($testCase, AdminPermission::AdminDashboardView);

    Livewire::test(ContentActivityChart::class)->assertForbidden();
});
