<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Filament\Pages\SystemInfo\SystemInfo;
use App\Modules\Admin\Jobs\GenerateMonitoringReport;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Queue;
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
        static fn (string $key): string => translatedTextIn($preferredLocale, "admin/system-info.{$key}"),
        ['title', 'description', 'services.no_data', 'sheet.heading', 'sheet.description', 'groups.versions', 'sheet.descriptions.versions', 'groups.environment', 'sheet.descriptions.environment', 'groups.drivers', 'sheet.descriptions.drivers', 'groups.optimization', 'sheet.descriptions.optimization'],
    ));
})->with(PreferredLocale::cases());

it('shows the services before the technical sheet', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    App::setLocale(PreferredLocale::ENGLISH->value);

    Livewire::test(SystemInfo::class)->assertSeeTextInOrder([
        translatedTextIn(PreferredLocale::ENGLISH, 'admin/system-info.services.descriptions.reverb'),
        translatedTextIn(PreferredLocale::ENGLISH, 'admin/system-info.services.descriptions.horizon'),
        translatedTextIn(PreferredLocale::ENGLISH, 'admin/system-info.sheet.heading'),
        translatedTextIn(PreferredLocale::ENGLISH, 'admin/system-info.groups.versions'),
    ]);
});

it('sums up the services that work and links each one to its health check', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    App::setLocale(PreferredLocale::ENGLISH->value);
    storeHealthHistoryRun('Reverb', 'ok', [], now()->subMinute()->toDateTimeString());
    storeHealthHistoryRun('Horizon', 'ok', [], now()->subMinute()->toDateTimeString());

    Livewire::test(SystemInfo::class)
        ->assertSeeText('All 2 services are working')
        ->assertDontSeeText('have problems')
        ->assertSeeHtml('href="'.ViewHealthCheck::getUrl(['check' => 'Reverb']).'"')
        ->assertSeeHtml('href="'.ViewHealthCheck::getUrl(['check' => 'Horizon']).'"');
});

it('names the services with problems and since when, with the known message of their check', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00'));
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    App::setLocale(PreferredLocale::ENGLISH->value);
    storeHealthHistoryRun('Reverb', 'ok', [], '2026-12-14 11:59:00');
    storeHealthHistoryRun('Horizon', 'failed', [], '2026-12-14 11:48:00', 'Horizon is not running.');

    Livewire::test(SystemInfo::class)
        ->assertSeeText('1 of 2 services has problems')
        ->assertSeeText('Horizon has problems: check its health check.')
        ->assertSeeText(translatedTextIn(PreferredLocale::ENGLISH, 'admin/health.messages.horizon_is_not_running').' · since 12 minutes ago');
});

it('tells when a service was last checked', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00'));
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    App::setLocale(PreferredLocale::ENGLISH->value);
    storeHealthHistoryRun('Reverb', 'failed', [], '2026-12-14 10:00:00', 'The server does not answer.');

    Livewire::test(SystemInfo::class)
        ->assertSeeText(translatedTextIn(PreferredLocale::ENGLISH, 'admin/system-info.values.failing'))
        ->assertSeeText('Last checked: 2 hours ago')
        ->assertSeeText('Failing · since 2 hours ago')
        ->assertDontSeeText('The server does not answer.');
});

it('suggests generating the cached files only in production', function (string $environment, bool $suggests): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    App::setLocale(PreferredLocale::ENGLISH->value);
    App::detectEnvironment(static fn (): string => $environment);

    $testable = Livewire::test(SystemInfo::class);

    if ($suggests) {
        $testable->assertSeeHtml('data-system-optimize-hint')->assertSeeHtml('<code class="font-mono">php artisan optimize</code>');
    } else {
        $testable->assertDontSeeHtml('data-system-optimize-hint');
    }
})->with([
    'production' => ['production', true],
    'local' => ['local', false],
]);

it('marks a local environment on the technical sheet', function (string $environment, bool $isMarked): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    App::setLocale(PreferredLocale::ENGLISH->value);
    App::detectEnvironment(static fn (): string => $environment);
    $localEnvironment = translatedTextIn(PreferredLocale::ENGLISH, 'admin/system-info.sheet.local_environment');

    $testable = Livewire::test(SystemInfo::class);

    $isMarked ? $testable->assertSeeText($localEnvironment) : $testable->assertDontSeeText($localEnvironment);
})->with([
    'local' => ['local', true],
    'production' => ['production', false],
]);

it('forbids the system page and hides it from the navigation without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    expect(SystemInfo::canAccess())->toBeFalse();

    $this->get(SystemInfo::getUrl(isAbsolute: false))->assertForbidden();
    $this->get('/admin')->assertOk()->assertDontSeeHtml('/admin/system-info');
});

it('exports the system report of the chosen period', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    Queue::fake();

    $testable = Livewire::test(SystemInfo::class);
    $testable->__call('mountAction', ['requestReport']);
    $testable
        ->set('mountedActions.0.data.period_days', 90)
        ->call('callMountedAction')
        ->assertSet('mountedActions', []);

    expect(MonitoringReport::query()->sole()->toArray())->toMatchArray([
        'type' => 'system',
        'target_key' => null,
        'period_days' => 90,
    ]);
    Queue::assertPushed(GenerateMonitoringReport::class, 1);
});

it('rejects a report period that was tampered with', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    Queue::fake();

    $testable = Livewire::test(SystemInfo::class);
    $testable->__call('mountAction', ['requestReport']);
    $testable
        ->set('mountedActions.0.data.period_days', 8)
        ->call('callMountedAction')
        ->assertHasErrors('mountedActions.0.data.period_days');

    expect(MonitoringReport::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});
