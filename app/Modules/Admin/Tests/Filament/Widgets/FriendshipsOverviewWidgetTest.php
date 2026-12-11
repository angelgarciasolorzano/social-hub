<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Widgets\FriendshipsOverviewWidget;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\QueryLog;
use App\Modules\Friendship\Models\Friendship;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The metrics the widget shows to the signed-in administrator, by key.
 *
 * @return array<string, array{value: int, trend: list<float>|null, trendPoints: string|null}>
 */
function friendshipsOverviewMetrics(): array
{
    $component = Livewire::test(FriendshipsOverviewWidget::class)->instance();

    throw_unless($component instanceof FriendshipsOverviewWidget, LogicException::class, 'The friendships widget must be mounted.');

    $metrics = [];

    foreach ($component->getMetrics() as $metric) {
        $metrics[$metric['key']] = [
            'value' => $metric['value'],
            'trend' => $metric['trend'],
            'trendPoints' => $metric['trendPoints'],
        ];
    }

    return $metrics;
}

function backdateFriendship(Friendship $friendship, string $createdAt, ?string $acceptedAt = null): void
{
    $friendship->forceFill(['created_at' => $createdAt, 'accepted_at' => $acceptedAt])->save();
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-30 12:00:00'));

    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('shows the accepted and pending totals with a thirty day chart each', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader);

    backdateFriendship(createFriendship(), '2026-01-01 10:00:00', '2026-01-02 10:00:00');
    backdateFriendship(createFriendship(), '2026-05-20 10:00:00', '2026-06-01 10:00:00');
    backdateFriendship(createFriendship(), '2026-06-29 10:00:00', '2026-06-30 09:00:00');
    backdateFriendship(createFriendRequest(), '2026-06-30 08:00:00');
    backdateFriendship(createFriendRequest(), '2026-05-01 08:00:00');

    $metrics = friendshipsOverviewMetrics();
    $acceptedChart = $metrics['accepted']['trend'] ?? [];
    $pendingChart = $metrics['pending']['trend'] ?? [];

    expect(array_keys($metrics))->toBe(['accepted', 'pending', 'new'])
        ->and($metrics['accepted']['value'])->toBe(3)
        ->and($acceptedChart)->toHaveCount(30)
        ->and($acceptedChart[0] ?? null)->toBe(1.0)
        ->and($acceptedChart[29] ?? null)->toBe(1.0)
        ->and(array_sum($acceptedChart))->toBe(2.0)
        ->and($metrics['pending']['value'])->toBe(2)
        ->and($pendingChart)->toHaveCount(30)
        ->and(array_sum($pendingChart))->toBe(1.0)
        ->and($metrics['new']['value'])->toBe(2)
        ->and($metrics['new']['trend'])->toBeNull();
});

it('shows zeros when there are no friendships', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader);

    $metrics = friendshipsOverviewMetrics();

    expect($metrics['accepted']['value'])->toBe(0)
        ->and($metrics['pending']['value'])->toBe(0)
        ->and($metrics['new']['value'])->toBe(0)
        ->and($metrics['accepted']['trend'])->toBe(array_fill(0, 30, 0.0));
});

it('draws a flat line along the bottom for a trend without data and scales the highest day to the top', function (): void {
    expect(FriendshipsOverviewWidget::trendPoints([0.0, 0.0, 0.0]))->toBe('0,31 50,31 100,31')
        ->and(FriendshipsOverviewWidget::trendPoints([0.0, 2.0, 1.0]))->toBe('0,31 50,1 100,16');
});

it('shows the widget in Spanish', function (): void {
    app()->setLocale('es');

    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader);

    Livewire::test(FriendshipsOverviewWidget::class)
        ->assertSeeText('Amistades')
        ->assertSeeText('Solicitudes pendientes')
        ->assertSeeText('Amistades nuevas (30 días)')
        ->assertSeeText('Esperan respuesta')
        ->assertSeeHtml('aria-label="Tendencia de los últimos 30 días"')
        ->assertDontSeeText('Pending requests');
});

it('hides the widget from the dashboard without admin.users.friendships', function (): void {
    $authenticatedUser = createUser();
    $authenticatedUser->assignRole(AdminRole::Admin->value);
    grantAdminPermissionThroughTestRole($authenticatedUser, AdminPermission::AdminDashboardView);

    $this->actingAs($authenticatedUser, 'admin');

    expect(FriendshipsOverviewWidget::canView())->toBeFalse();

    Livewire::test(FriendshipsOverviewWidget::class)->assertForbidden();
});

it('is discovered by the panel and shown with admin.users.friendships', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader);

    expect(AdminFilamentTestContext::adminPanel()->getWidgets())->toContain(FriendshipsOverviewWidget::class)
        ->and(FriendshipsOverviewWidget::canView())->toBeTrue();
});

it('reads 3 or 30 friendships with the same number of queries', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader);

    $render = static fn (): array => friendshipsOverviewMetrics();

    foreach (range(1, 3) as $sequence) {
        $sequence % 2 === 0 ? createFriendship() : createFriendRequest();
    }

    QueryLog::count($render);
    $fewQueries = QueryLog::count($render);

    foreach (range(1, 27) as $sequence) {
        $sequence % 2 === 0 ? createFriendship() : createFriendRequest();
    }

    expect(QueryLog::count($render))->toBe($fewQueries);
});

it('sits last in the side column, filling it', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminUsersReader);

    $component = Livewire::test(FriendshipsOverviewWidget::class)->instance();

    throw_unless($component instanceof FriendshipsOverviewWidget, LogicException::class, 'The friendships widget must be mounted.');

    expect(FriendshipsOverviewWidget::getSort())->toBe(9)
        ->and(FriendshipsOverviewWidget::getDashboardColumn())->toBe('side')
        ->and($component->getColumnSpan())->toBe('full');
});
