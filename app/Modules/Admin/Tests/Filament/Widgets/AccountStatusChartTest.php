<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Widgets\AccountStatusChart;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use App\User\Enums\AccountStatus;
use App\User\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

function actingAsAccountStatusAdministrator(TestCase $testCase, AdminPermission ...$adminPermissions): void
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
 * @param  array<string, mixed>  $attributes
 */
function createAccountStatusUser(array $attributes = []): User
{
    $user = createUser();
    $user->forceFill($attributes)->save();

    return $user;
}

function mountedAccountStatusChart(): AccountStatusChart
{
    $component = Livewire::test(AccountStatusChart::class)->instance();

    throw_unless($component instanceof AccountStatusChart, LogicException::class, 'The account status chart must be mounted.');

    return $component;
}

/**
 * @return array<mixed>
 */
function accountStatusChartData(AccountStatusChart $accountStatusChart): array
{
    $chartData = new ReflectionMethod(AccountStatusChart::class, 'getData')->invoke($accountStatusChart);

    throw_unless(is_array($chartData), LogicException::class, 'The account status chart must return its data.');

    return $chartData;
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
});

it('splits the accounts into active and verified, active without verification, and suspended', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsAccountStatusAdministrator($testCase, AdminPermission::AdminUsersViewAny);
    createAccountStatusUser();
    createAccountStatusUser();
    createAccountStatusUser(['email_verified_at' => null]);
    createAccountStatusUser(['email_verified_at' => null]);
    createAccountStatusUser(['status' => AccountStatus::Suspended]);

    $chartData = accountStatusChartData(mountedAccountStatusChart());

    expect($chartData['labels'] ?? null)->toBe(['Active and verified', 'Active, not verified', 'Suspended'])
        ->and(data_get($chartData, 'datasets.0.data'))->toBe([3, 2, 1])
        ->and(data_get($chartData, 'datasets.0.label'))->toBe('Accounts');
});

it('reads every slice in a single query', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsAccountStatusAdministrator($testCase, AdminPermission::AdminUsersViewAny);
    createAccountStatusUser(['status' => AccountStatus::Suspended]);
    $accountStatusChart = mountedAccountStatusChart();

    DB::enableQueryLog();
    accountStatusChartData($accountStatusChart);
    DB::disableQueryLog();

    expect(DB::getQueryLog())->toHaveCount(1);
});

it('shares the third row with the registrations chart when the administrator may see both', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsAccountStatusAdministrator($testCase, AdminPermission::AdminUsersViewAny, AdminPermission::AdminDashboardView);

    expect(AccountStatusChart::getSort())->toBe(4)
        ->and(mountedAccountStatusChart()->getColumnSpan())->toBe(['md' => 2, 'xl' => 1]);
});

it('takes the whole row when the administrator may not see the registrations chart', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsAccountStatusAdministrator($testCase, AdminPermission::AdminUsersViewAny);

    expect(mountedAccountStatusChart()->getColumnSpan())->toBe('full');
});

it('forbids the chart to an administrator who may not list users', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    actingAsAccountStatusAdministrator($testCase, AdminPermission::AdminDashboardView);

    Livewire::test(AccountStatusChart::class)->assertForbidden();
});
