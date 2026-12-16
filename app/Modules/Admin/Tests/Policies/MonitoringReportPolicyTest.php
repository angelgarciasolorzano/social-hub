<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Models\MonitoringReport;
use App\Modules\Admin\Policies\MonitoringReportPolicy;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Models\User;
use Illuminate\Support\Facades\Gate;

beforeEach(function (): void {
    $this->seed(AdminAuthorizationSeeder::class);
});

function monitoringAdministrator(AdminRole $adminRole): User
{
    $user = createUser();
    $user->assignRole(AdminRole::Admin->value, $adminRole->value);

    return $user;
}

/**
 * Which of the abilities the user has over the report.
 *
 * @param  list<string>  $abilities
 * @return list<string>
 */
function allowedReportAbilities(array $abilities, User $user, MonitoringReport $monitoringReport): array
{
    return array_values(array_filter(
        $abilities,
        static fn (string $ability): bool => Gate::forUser($user)->allows($ability, $monitoringReport),
    ));
}

it('is the policy of the reports', function (): void {
    expect(Gate::getPolicyFor(MonitoringReport::class))->toBeInstanceOf(MonitoringReportPolicy::class);
});

it('lets a reader use the report of somebody else but only an operator delete it', function (AdminRole $adminRole, array $expectedAbilities): void {
    $monitoringReport = MonitoringFactories::report()->ready()->createOne();

    expect(allowedReportAbilities(['viewAny', 'view', 'download', 'create', 'delete'], monitoringAdministrator($adminRole), $monitoringReport))
        ->toBe($expectedAbilities);
})->with([
    'reader' => [AdminRole::AdminMonitoringReader, ['viewAny', 'view', 'download', 'create']],
    'operator' => [AdminRole::AdminMonitoringOperator, ['viewAny', 'view', 'download', 'create', 'delete']],
    'another section' => [AdminRole::AdminUsersReader, []],
]);

it('lets a reader delete their own report', function (): void {
    $user = monitoringAdministrator(AdminRole::AdminMonitoringReader);
    $monitoringReport = MonitoringFactories::report()->ready()->createOne(['requested_by_user_id' => $user->id]);

    expect(allowedReportAbilities(['delete'], $user, $monitoringReport))->toBe(['delete']);
});

it('denies everything over their own report to who no longer sees the monitoring', function (): void {
    $user = monitoringAdministrator(AdminRole::AdminUsersReader);
    $monitoringReport = MonitoringFactories::report()->ready()->createOne(['requested_by_user_id' => $user->id]);

    expect(allowedReportAbilities(['viewAny', 'view', 'download', 'create', 'delete'], $user, $monitoringReport))->toBeEmpty();
});

it('leaves the report of a deleted account to the operators', function (): void {
    $monitoringReport = MonitoringFactories::report()->ready()->createOne(['requested_by_user_id' => null]);

    expect(allowedReportAbilities(['delete'], monitoringAdministrator(AdminRole::AdminMonitoringReader), $monitoringReport))
        ->toBeEmpty()
        ->and(allowedReportAbilities(['delete'], monitoringAdministrator(AdminRole::AdminMonitoringOperator), $monitoringReport))
        ->toBe(['delete']);
});

it('denies every other change of the report even to an operator who asked for it', function (): void {
    $abilities = ['update', 'deleteAny', 'restore', 'restoreAny', 'forceDelete', 'forceDeleteAny', 'replicate', 'reorder'];
    $user = monitoringAdministrator(AdminRole::AdminMonitoringOperator);
    $monitoringReport = MonitoringFactories::report()->ready()->createOne(['requested_by_user_id' => $user->id]);

    expect(allowedReportAbilities($abilities, $user, $monitoringReport))
        ->toBeEmpty()
        ->and(array_filter($abilities, static fn (string $ability): bool => ! method_exists(MonitoringReportPolicy::class, $ability)))
        ->toBeEmpty();
});
