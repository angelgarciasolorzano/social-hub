<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Backups\BackupManagement;
use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Posts\PostResource;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Services\DashboardBackupSummaryCache;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Announcement\Database\Factories\AnnouncementFactory;
use App\Modules\Comment\Database\Factories\CommentFactory;
use App\Modules\Post\Database\Factories\PostFactory;
use App\Modules\Post\Models\Post;
use App\User\Enums\AccountStatus;
use App\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * An administrator holding the given permissions, signed in on the admin guard.
 */
function actingAsKeyIndicatorsAdministrator(TestCase $testCase, AdminPermission ...$adminPermissions): User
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

    return $user;
}

/**
 * Every permission that shows a card.
 *
 * @return list<AdminPermission>
 */
function keyIndicatorsPermissions(): array
{
    return [
        AdminPermission::AdminDashboardView,
        AdminPermission::AdminUsersViewAny,
        AdminPermission::AdminPostsViewAny,
        AdminPermission::AdminPostsView,
        AdminPermission::AdminAnnouncementsViewAny,
        AdminPermission::AdminBackupsView,
    ];
}

/**
 * The cards of the widget, as the administrator signed in sees them.
 *
 * @return list<array{label: string, value: string, description: string, url: string|null, chart: array<float>|null}>
 */
function keyIndicatorCards(): array
{
    $component = Livewire::test(KeyIndicatorsWidget::class)->instance();

    throw_unless($component instanceof KeyIndicatorsWidget, LogicException::class, 'The key indicators widget must be mounted.');

    $stats = new ReflectionMethod(StatsOverviewWidget::class, 'getCachedStats')->invoke($component);

    throw_unless(is_array($stats), LogicException::class, 'The key indicators widget must return its cards.');

    $cards = [];

    foreach ($stats as $stat) {
        throw_unless($stat instanceof Stat, LogicException::class, 'Every card must be a stat.');

        $label = $stat->getLabel();
        $description = $stat->getDescription();
        $value = $stat->getValue();
        /** @var array<float>|null $chart */
        $chart = $stat->getChart();

        $cards[] = [
            'label' => $label instanceof Htmlable ? $label->toHtml() : (string) $label,
            'value' => is_scalar($value) ? (string) $value : '',
            'description' => $description instanceof Htmlable ? $description->toHtml() : (string) $description,
            'url' => $stat->getUrl(),
            'chart' => $chart,
        ];
    }

    return $cards;
}

/**
 * The card with the given label.
 *
 * @return array{label: string, value: string, description: string, url: string|null, chart: array<float>|null}
 */
function keyIndicatorCard(string $label): array
{
    foreach (keyIndicatorCards() as $card) {
        if ($card['label'] === $label) {
            return $card;
        }
    }

    throw new LogicException("There is no '{$label}' card.");
}

/**
 * @param  array<string, mixed>  $attributes
 */
function createKeyIndicatorUser(array $attributes): User
{
    $user = createUser();
    $user->forceFill($attributes)->save();

    return $user;
}

function createKeyIndicatorPost(string $createdAt): Post
{
    return PostFactory::new()->createOne(['created_at' => $createdAt]);
}

function createKeyIndicatorComment(string $createdAt): void
{
    CommentFactory::new()
        ->for(PostFactory::new()->createOne(['created_at' => '2026-01-01 00:00:00']), 'commentable')
        ->createOne(['created_at' => $createdAt]);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));
    config()->set('backup.backup.name', 'social-hub-test');
    config()->set('backup.monitor_backups.0.name', 'social-hub-test');
    Cache::forget(DashboardBackupSummaryCache::KEY);
    Storage::fake('backups');

    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('shows every card in order, each with its link, to an administrator who may see everything', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsKeyIndicatorsAdministrator($testCase, ...keyIndicatorsPermissions());
    AnnouncementFactory::new()->active()->createOne();
    storeBackupArchive((new RunDatabaseBackup)->filename, 'dashboard backup', now()->subMinutes(30));

    $cards = keyIndicatorCards();

    expect(array_column($cards, 'label'))->toBe([
        'Accounts',
        'Active users (7 days)',
        'Posts (7 days)',
        'Comments (7 days)',
        'Visible announcements',
        'Latest backup',
    ])
        ->and(array_column($cards, 'url'))->toBe([
            UserResource::getUrl('index', panel: 'admin'),
            UserResource::getUrl('index', panel: 'admin'),
            PostResource::getUrl('index', panel: 'admin'),
            PostResource::getUrl('index', panel: 'admin'),
            AnnouncementResource::getUrl('index', panel: 'admin'),
            BackupManagement::getUrl(panel: 'admin'),
        ])
        ->and($cards[4]['value'])->toBe('1')
        ->and($cards[5]['value'])->toBe('30 minutes ago');
});

it('shows only the cards the administrator may see', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsKeyIndicatorsAdministrator($testCase, AdminPermission::AdminPostsViewAny);

    expect(array_column(keyIndicatorCards(), 'label'))->toBe(['Posts (7 days)']);
});

it('shows the accounts card without a link to a dashboard reader who may not list users', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsKeyIndicatorsAdministrator($testCase, AdminPermission::AdminDashboardView);
    createKeyIndicatorUser(['email_verified_at' => null]);

    expect(keyIndicatorCards())->toHaveCount(1)
        ->and(keyIndicatorCard('Accounts')['value'])->toBe('2 accounts · 50% verified')
        ->and(keyIndicatorCard('Accounts')['url'])->toBeNull();
});

it('counts the active accounts that signed in during the last seven days and the suspended ones', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsKeyIndicatorsAdministrator($testCase, AdminPermission::AdminUsersViewAny);
    createKeyIndicatorUser(['last_login_at' => '2026-06-09 00:00:00']);
    createKeyIndicatorUser(['last_login_at' => '2026-06-15 08:00:00']);
    createKeyIndicatorUser(['last_login_at' => '2026-06-08 23:59:59']);
    createKeyIndicatorUser(['last_login_at' => '2026-06-14 08:00:00', 'status' => AccountStatus::Suspended]);

    $card = keyIndicatorCard('Active users (7 days)');

    expect($card['value'])->toBe('2')
        ->and($card['description'])->toBe('1 suspended account')
        ->and($card['chart'])->toBe([1.0, 0.0, 0.0, 0.0, 0.0, 0.0, 1.0]);
});

it('compares the posts and comments of the last seven days with the seven before', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsKeyIndicatorsAdministrator($testCase, AdminPermission::AdminPostsViewAny, AdminPermission::AdminPostsView);

    foreach (['2026-06-01 23:59:59', '2026-06-02 00:00:00', '2026-06-03 10:00:00', '2026-06-04 10:00:00', '2026-06-08 23:59:59'] as $createdAt) {
        createKeyIndicatorPost($createdAt);
    }

    createKeyIndicatorPost('2026-06-09 00:00:00');
    createKeyIndicatorPost('2026-06-15 10:00:00');

    foreach (['2026-06-05 10:00:00', '2026-06-06 10:00:00'] as $createdAt) {
        createKeyIndicatorComment($createdAt);
    }

    foreach (['2026-06-10 10:00:00', '2026-06-10 11:00:00', '2026-06-12 10:00:00'] as $createdAt) {
        createKeyIndicatorComment($createdAt);
    }

    $postsCard = keyIndicatorCard('Posts (7 days)');
    $commentsCard = keyIndicatorCard('Comments (7 days)');

    expect($postsCard['value'])->toBe('2')
        ->and($postsCard['description'])->toBe('-50% compared with the previous 7 days')
        ->and($postsCard['chart'])->toBe([1.0, 0.0, 0.0, 0.0, 0.0, 0.0, 1.0])
        ->and($commentsCard['value'])->toBe('3')
        ->and($commentsCard['description'])->toBe('+50% compared with the previous 7 days');
});

it('says when there was nothing to compare with', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsKeyIndicatorsAdministrator($testCase, AdminPermission::AdminPostsViewAny);
    createKeyIndicatorPost('2026-06-12 10:00:00');

    expect(keyIndicatorCard('Posts (7 days)')['description'])->toBe('Nothing in the previous 7 days');
});

it('keeps the other cards when the backup storage fails', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsKeyIndicatorsAdministrator($testCase, AdminPermission::AdminPostsViewAny, AdminPermission::AdminBackupsView);
    config()->set('backup.backup.destination.disks', []);
    Exceptions::fake();

    $cards = keyIndicatorCards();

    expect(array_column($cards, 'label'))->toBe(['Posts (7 days)', 'Latest backup'])
        ->and($cards[1]['value'])->toBe('Unavailable')
        ->and($cards[1]['description'])->toBe('The backup summary could not be loaded');

    Exceptions::assertReported(RuntimeException::class);
});

it('runs the same number of queries whatever the number of rows', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsKeyIndicatorsAdministrator($testCase, ...array_filter(
        keyIndicatorsPermissions(),
        static fn (AdminPermission $adminPermission): bool => $adminPermission !== AdminPermission::AdminBackupsView,
    ));

    $queryCount = static function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        keyIndicatorCards();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    createKeyIndicatorPost('2026-06-12 10:00:00');
    createKeyIndicatorComment('2026-06-12 10:00:00');
    $queryCount();
    $fewRowsQueryCount = $queryCount();

    foreach (range(1, 5) as $dayOffset) {
        createKeyIndicatorPost("2026-06-1{$dayOffset} 10:00:00");
        createKeyIndicatorComment("2026-06-0{$dayOffset} 10:00:00");
        AnnouncementFactory::new()->active()->createOne();
    }

    expect($queryCount())->toBe($fewRowsQueryCount);
});

it('forbids the widget to an administrator who may see no card', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsKeyIndicatorsAdministrator($testCase);

    Livewire::test(KeyIndicatorsWidget::class)->assertForbidden();
});
