<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Database\Factories\ActivityLogFactory;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Dashboard;
use App\Modules\Admin\Filament\Widgets\AccountStatusChart;
use App\Modules\Admin\Filament\Widgets\ContentActivityChart;
use App\Modules\Admin\Filament\Widgets\FriendshipsOverviewWidget;
use App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget;
use App\Modules\Admin\Filament\Widgets\NeedsAttentionWidget;
use App\Modules\Admin\Filament\Widgets\RecentActivityTable;
use App\Modules\Admin\Filament\Widgets\RegistrationsChart;
use App\Modules\Admin\Filament\Widgets\RegistrationSummaryWidget;
use App\Modules\Admin\Filament\Widgets\RunningAnnouncementsTable;
use App\Modules\Admin\Filament\Widgets\SystemHealthWidget;
use App\Modules\Admin\Services\DashboardBackupSummaryCache;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\RegistrationDashboardTestData;
use App\Modules\Announcement\Enums\AnnouncementStatus;
use App\Modules\Announcement\Tests\Support\AnnouncementTestData;
use App\Modules\Comment\Database\Factories\CommentFactory;
use App\Modules\Friendship\Database\Factories\FriendshipFactory;
use App\Modules\Like\Database\Factories\LikeFactory;
use App\Modules\Post\Database\Factories\PostFactory;
use App\Modules\Post\Models\Post;
use App\Modules\User\Database\Factories\AccountStatusChangeFactory;
use App\Modules\User\Enums\AccountStatus;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Livewire as LivewireComponent;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Tests\TestCase;

/**
 * An administrator holding every admin permission, signed in on the admin guard with app authentication set up.
 */
function actingAsFullDashboardAdministrator(TestCase $testCase): User
{
    $user = createUser();
    $user->assignRole(AdminRole::Admin->value);
    $user->givePermissionTo(array_map(
        static fn (AdminPermission $adminPermission): string => $adminPermission->value,
        AdminPermission::cases(),
    ));
    $user->saveAppAuthenticationSecret('filament-test-secret');

    $testCase->actingAs($user, 'admin');

    return $user;
}

/**
 * The dashboard widgets the signed-in administrator sees, in the order of the page, each mounted, with its column
 * span.
 *
 * @return array<class-string<Widget>, int|string|array<string, int|string|null>>
 */
function visibleDashboardWidgets(): array
{
    $widgets = [];

    foreach ((new Dashboard)->getWidgets() as $widget) {
        $widgetClass = $widget instanceof WidgetConfiguration ? $widget->widget : $widget;

        if (! $widgetClass::canView()) {
            continue;
        }

        $component = Livewire::test($widgetClass)->instance();

        throw_unless($component instanceof Widget, LogicException::class, 'Every dashboard widget must mount.');

        $widgets[$widgetClass] = $component->getColumnSpan();
    }

    return $widgets;
}

/**
 * The layout of the dashboard for the signed-in administrator, read from the page's schema: the widgets of the
 * full-width rows, then each column with its span and its widgets.
 *
 * @return list<string|array{span: array<string, int|string|null>|int|string|null, widgets: list<string>}>
 */
function dashboardLayout(): array
{
    $dashboard = Livewire::test(Dashboard::class)->instance();

    throw_unless($dashboard instanceof Dashboard, LogicException::class, 'The dashboard must mount.');

    $pageGrid = collect($dashboard->getSchema('content')?->getComponents() ?? [])
        ->first(static fn (mixed $component): bool => $component instanceof Grid);

    throw_unless($pageGrid instanceof Grid, LogicException::class, 'The dashboard must lay its widgets out on a grid.');

    $widgetClass = static function (mixed $component): string {
        throw_unless($component instanceof LivewireComponent, LogicException::class, 'A dashboard cell must be a widget or a column.');

        return $component->getComponent();
    };

    $layout = [];

    foreach ($pageGrid->getChildSchema()?->getComponents() ?? [] as $component) {
        $layout[] = $component instanceof Grid
            ? [
                'span' => $component->getColumnSpan(),
                'widgets' => array_values(array_map($widgetClass, $component->getChildSchema()?->getComponents() ?? [])),
            ]
            : $widgetClass($component);
    }

    return $layout;
}

/**
 * The given number of rows of every kind the dashboard counts, lists or charts.
 */
function seedDashboardRows(int $count): void
{
    foreach (range(1, $count) as $position) {
        $author = createUser();
        $author->forceFill(['last_login_at' => now()->subDays($position % 7)])->save();

        $post = PostFactory::new()->createOne(['user_id' => $author->id, 'created_at' => now()->subDays($position % 7)]);
        CommentFactory::new()->for($post, 'commentable')->createOne(['created_at' => now()->subDays($position % 7)]);
        LikeFactory::new()->createOne(['likeable_id' => $post->id, 'likeable_type' => Post::MORPH_NAME]);
        FriendshipFactory::new()->accepted()->createOne();
        ActivityLogFactory::new()->causedBy($author)->performedOn($post)->createOne();
        AnnouncementTestData::factory()->active()->withButton()->clickedBy([$author])->dismissedBy([$author])->createOne();

        $announcementInReview = AnnouncementTestData::factory()->withStatus(AnnouncementStatus::InReview)->createOne();
        AnnouncementTestData::recordSubmission($announcementInReview, CarbonImmutable::now()->subDays($position % 4));

        $suspendedUser = createUser();
        $suspendedUser->forceFill(['status' => AccountStatus::Suspended])->save();
        AccountStatusChangeFactory::new()->suspended()->for($suspendedUser)->createOne();

        $monitoredScheduledTask = new MonitoredScheduledTask;
        $monitoredScheduledTask->forceFill([
            'name' => 'dashboard:task-'.$count.'-'.$position,
            'type' => 'command',
            'cron_expression' => '0 3 * * *',
            'grace_time_in_minutes' => 5,
            'last_started_at' => now()->subDays($position % 3),
            'last_finished_at' => now()->subDays($position % 3)->addMinute(),
        ])->save();

        $healthCheckResultHistoryItem = new HealthCheckResultHistoryItem;
        $healthCheckResultHistoryItem->forceFill([
            'check_name' => 'DashboardCheck'.$position,
            'check_label' => 'Dashboard check '.$position,
            'status' => ['ok', 'warning', 'failed'][$position % 3],
            'notification_message' => '',
            'short_summary' => '',
            'meta' => [],
            'ended_at' => now(),
            'batch' => 'dashboard-run-'.$count,
        ])->save();
    }
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('registers the module dashboard in place of the Filament one', function (): void {
    $pages = AdminFilamentTestContext::adminPanel()->getPages();

    expect($pages)->toContain(Dashboard::class)
        ->and($pages)->not->toContain(BaseDashboard::class)
        ->and(array_count_values($pages)[Dashboard::class])->toBe(1);
});

it('serves the dashboard from a single route', function (): void {
    $dashboardRoutes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $routingRoute): bool => $routingRoute->getName() === 'filament.admin.pages.dashboard');

    expect($dashboardRoutes)->toHaveCount(1)
        ->and($dashboardRoutes->first()?->getActionName())->toStartWith(Dashboard::class);
});

it('lays the widgets out on a three-column grid on wide screens', function (): void {
    expect((new Dashboard)->getColumns())->toBe(['md' => 2, 'xl' => 3]);
});

it('registers no navigation or Filament information widgets', function (): void {
    expect(AdminFilamentTestContext::adminPanel()->getWidgets())
        ->not->toContain(AccountWidget::class)
        ->not->toContain(FilamentInfoWidget::class)
        ->not->toContain('App\Modules\Admin\Filament\Widgets\AdminQuickLinksWidget');
});

it('renders the dashboard for administrators who enter the panel', function (): void {
    $authenticatedUser = createUser();
    $authenticatedUser->assignRole([AdminRole::Admin->value, AdminRole::AdminDashboardReader->value]);
    $authenticatedUser->saveAppAuthenticationSecret('filament-test-secret');

    $this->actingAs($authenticatedUser, 'admin')
        ->get(Dashboard::getUrl(panel: 'admin'))
        ->assertOk();

    Livewire::test(Dashboard::class)->assertOk();
});

it('keeps denying the dashboard to users without panel access', function (): void {
    $this->actingAs(createUser(), 'admin')
        ->get(Dashboard::getUrl(panel: 'admin'))
        ->assertForbidden();
});

it('lays the full-width rows out first and the main and side columns under them for a full administrator', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsFullDashboardAdministrator($testCase);

    expect(dashboardLayout())->toBe([
        KeyIndicatorsWidget::class,
        ContentActivityChart::class,
        [
            'span' => ['default' => 'full', 'xl' => 2],
            'widgets' => [RegistrationsChart::class, RecentActivityTable::class, RunningAnnouncementsTable::class],
        ],
        [
            'span' => ['default' => 'full', 'xl' => 1],
            'widgets' => [AccountStatusChart::class, NeedsAttentionWidget::class, SystemHealthWidget::class, FriendshipsOverviewWidget::class],
        ],
    ])
        ->and(array_values(array_unique(visibleDashboardWidgets(), SORT_REGULAR)))->toBe(['full']);
});

it('gives the main column the whole width to a dashboard reader, who sees no side widget', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $testCase->actingAs(RegistrationDashboardTestData::createDashboardReader(), 'admin');

    expect(dashboardLayout())->toBe([
        KeyIndicatorsWidget::class,
        [
            'span' => ['default' => 'full', 'xl' => 'full'],
            'widgets' => [RegistrationsChart::class],
        ],
    ]);
});

it('gives the side column the whole width to an administrator who sees no main widget', function (): void {
    $authenticatedUser = createUser();
    $authenticatedUser->assignRole(AdminRole::Admin->value);
    $authenticatedUser->givePermissionTo(AdminPermission::AdminUsersFriendships->value);

    $this->actingAs($authenticatedUser, 'admin');

    expect(dashboardLayout())->toBe([
        [
            'span' => ['default' => 'full', 'xl' => 'full'],
            'widgets' => [FriendshipsOverviewWidget::class],
        ],
    ]);
});

it('gives the side column the whole width to a monitoring reader, who sees what needs attention and the system health', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    expect(dashboardLayout())->toBe([
        [
            'span' => ['default' => 'full', 'xl' => 'full'],
            'widgets' => [NeedsAttentionWidget::class, SystemHealthWidget::class],
        ],
    ]);
});

it('runs no health or scheduled task query for an administrator without admin.monitoring.view', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsFullDashboardAdministrator($testCase)->revokePermissionTo(AdminPermission::AdminMonitoringView->value);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $testCase->get(Dashboard::getUrl(panel: 'admin'))->assertOk();
    $visibleWidgets = visibleDashboardWidgets();
    DB::disableQueryLog();

    $monitoringQueries = array_filter(
        array_column(DB::getQueryLog(), 'query'),
        static fn (string $query): bool => str_contains($query, 'health_check_result_history_items')
            || str_contains($query, 'monitored_scheduled_task'),
    );

    expect($visibleWidgets)->not->toHaveKey(SystemHealthWidget::class)
        ->and($monitoringQueries)
        ->toBeEmpty();
});

it('no longer registers the widgets the redesign replaced', function (): void {
    expect(AdminFilamentTestContext::adminPanel()->getWidgets())
        ->not->toContain(RegistrationSummaryWidget::class)
        ->not->toContain('App\Modules\Admin\Filament\Widgets\OperationalSummaryWidget');
});

it('loads the dashboard and its widgets with the same number of queries for 5 and 20 rows of each kind', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $testCase->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));

    config()->set('backup.backup.name', 'social-hub-test');
    config()->set('backup.monitor_backups.0.name', 'social-hub-test');
    Cache::forget(DashboardBackupSummaryCache::KEY);
    Storage::fake('backups');
    actingAsFullDashboardAdministrator($testCase);

    $queryCount = static function () use ($testCase): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $testCase->get(Dashboard::getUrl(panel: 'admin'))->assertOk();
        visibleDashboardWidgets();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    seedDashboardRows(5);
    $queryCount();
    $fewRowsQueryCount = $queryCount();

    seedDashboardRows(15);

    expect($queryCount())->toBe($fewRowsQueryCount);
});
