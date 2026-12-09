<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Dashboard;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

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
