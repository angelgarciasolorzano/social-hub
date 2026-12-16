<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\SystemInfo\SystemInfo;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;
use Livewire\Livewire;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('shows the system page and its navigation item to a monitoring reader', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(SystemInfo::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeHtml('/admin/system-info')
        ->assertSeeText(PHP_VERSION);
});

it('shows every group in the language of the panel', function (PreferredLocale $preferredLocale): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    App::setLocale($preferredLocale->value);

    Livewire::test(SystemInfo::class)->assertSeeText(array_map(
        static fn (string $key): string => translatedTextIn($preferredLocale, "admin/monitoring.system_info.{$key}"),
        ['title', 'description', 'groups.versions', 'groups.environment', 'groups.drivers', 'groups.optimization', 'groups.services'],
    ));
})->with(PreferredLocale::cases());

it('tells when a service was last checked', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00'));
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    App::setLocale(PreferredLocale::ENGLISH->value);
    storeHealthHistoryRun('Reverb', 'failed', [], '2026-12-14 10:00:00', 'The server does not answer.');

    Livewire::test(SystemInfo::class)
        ->assertSeeText(translatedTextIn(PreferredLocale::ENGLISH, 'admin/monitoring.system_info.values.failing'))
        ->assertSeeText('Last checked: 2 hours ago')
        ->assertDontSeeText('The server does not answer.');
});

it('forbids the system page and hides it from the navigation without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    expect(SystemInfo::canAccess())->toBeFalse();

    $this->get(SystemInfo::getUrl(isAbsolute: false))->assertForbidden();
    $this->get('/admin')->assertOk()->assertDontSeeHtml('/admin/system-info');
});
