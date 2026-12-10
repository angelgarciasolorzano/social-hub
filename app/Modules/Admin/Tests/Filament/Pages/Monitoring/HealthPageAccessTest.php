<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Livewire\Livewire;
use ShuvroRoy\FilamentSpatieLaravelHealth\Pages\HealthCheckResults;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;
use Spatie\Health\Facades\Health;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);

    Health::clearChecks()->checks([
        new class extends Check
        {
            public function run(): Result
            {
                return Result::make()->ok();
            }
        },
    ]);
});

it('shows the health page and its navigation to a monitoring reader', function (AdminRole $adminRole): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, $adminRole)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(HealthCheckResults::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeText('Health');
})->with([AdminRole::AdminMonitoringReader, AdminRole::AdminMonitoringOperator]);

it('puts the health page in the administration group in the panel language', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale('es');

    expect(HealthCheckResults::getNavigationGroup())->toBe('Administración')
        ->and(HealthCheckResults::getNavigationLabel())->toBe('Salud');
});

it('forbids the health page without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(HealthCheckResults::getUrl(isAbsolute: false))->assertForbidden();
});

it('lets a monitoring operator run the checks from the page', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);

    Livewire::test(HealthCheckResults::class)->call('refresh')->assertOk();

    expect(HealthCheckResultHistoryItem::query()->count())->toBe(1);
});

it('forbids a monitoring reader from running the checks', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(HealthCheckResults::class)->call('refresh')->assertForbidden();

    expect(HealthCheckResultHistoryItem::query()->exists())->toBeFalse();
});
