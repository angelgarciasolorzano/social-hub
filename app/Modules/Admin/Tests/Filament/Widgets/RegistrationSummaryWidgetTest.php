<?php

declare(strict_types=1);

use App\Modules\Admin\Filament\Widgets\RegistrationSummaryWidget;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\Admin\Tests\Support\RegistrationDashboardTestData;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Livewire;
use Tests\TestCase;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));

    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('shows the accounts and the share of them that are verified on one card', function (): void {
    $authenticatedUser = RegistrationDashboardTestData::createDashboardReader();

    $this->actingAs($authenticatedUser, 'admin');

    RegistrationDashboardTestData::createDashboardRegistration('2026-06-10 10:00:00');
    RegistrationDashboardTestData::createDashboardRegistration('2026-06-11 10:00:00', verified: false);

    Livewire::test(RegistrationSummaryWidget::class)
        ->assertSeeText('Accounts')
        ->assertSeeText('3 accounts · 67% verified')
        ->assertSeeText('All registered accounts and the share with a verified email address')
        ->assertDontSeeText('Total accounts')
        ->assertDontSeeText('Verified accounts')
        ->assertDontSeeText('Pending verification');
});

it('uses the singular for a single account', function (): void {
    $this->actingAs(RegistrationDashboardTestData::createDashboardReader(), 'admin');

    Livewire::test(RegistrationSummaryWidget::class)
        ->assertSeeText('1 account · 100% verified');
});

it('shows the account summary in Spanish, including pending verification', function (): void {
    app()->setLocale('es');

    $authenticatedUser = RegistrationDashboardTestData::createDashboardReader();

    $this->actingAs($authenticatedUser, 'admin');

    RegistrationDashboardTestData::createDashboardRegistration('2026-06-11 10:00:00', verified: false);

    Livewire::test(RegistrationSummaryWidget::class, ['showPendingVerification' => true])
        ->assertSeeText('Resumen de cuentas')
        ->assertSeeText('Cuentas')
        ->assertSeeText('2 cuentas · 50')
        ->assertSeeText('verificadas')
        ->assertSeeText('Todas las cuentas registradas y la parte con el correo electrónico verificado')
        ->assertSeeText('Verificación pendiente')
        ->assertSeeText('Cuentas que aún no verifican su correo electrónico')
        ->assertDontSeeText('Cuentas totales')
        ->assertDontSeeText('Account overview');
});

it('shows the seven day registration trend on the accounts card', function (): void {
    $authenticatedUser = RegistrationDashboardTestData::createDashboardReader();

    $this->actingAs($authenticatedUser, 'admin');

    RegistrationDashboardTestData::createDashboardRegistration('2026-06-09 08:00:00');
    RegistrationDashboardTestData::createDashboardRegistration('2026-06-10 08:00:00', verified: false);
    RegistrationDashboardTestData::createDashboardRegistration('2026-06-10 09:00:00');
    RegistrationDashboardTestData::createDashboardRegistration('2026-06-15 08:00:00', verified: false);

    $component = Livewire::test(RegistrationSummaryWidget::class)->instance();

    throw_unless($component instanceof RegistrationSummaryWidget, LogicException::class, 'The summary widget must be mounted.');

    /** @var RegistrationSummaryWidget $component */
    $statsMethod = new ReflectionMethod(StatsOverviewWidget::class, 'getCachedStats');

    $stats = $statsMethod->invoke($component);

    throw_unless(
        is_array($stats)
            && count($stats) === 1
            && $stats[0] instanceof Stat,
        LogicException::class,
        'The account summary must return one stat card.',
    );

    /** @var array{0: Stat} $stats */
    expect($stats[0]->getChart())
        ->toBe([1.0, 2.0, 0.0, 0.0, 0.0, 0.0, 1.0]);
});
