<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Policies\MonitoringIncidentPolicy;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Illuminate\Support\Facades\Gate;

beforeEach(function (): void {
    $this->seed(AdminAuthorizationSeeder::class);
});

/**
 * Which of the abilities an administrator with the given roles has over an incident.
 *
 * @param  list<string>  $abilities
 * @return list<string>
 */
function allowedIncidentAbilities(array $abilities, AdminRole ...$adminRoles): array
{
    $user = createUser();
    $user->assignRole(...array_map(static fn (AdminRole $adminRole): string => $adminRole->value, $adminRoles));

    $monitoringIncident = MonitoringFactories::incident()->createOne();

    return array_values(array_filter(
        $abilities,
        static fn (string $ability): bool => Gate::forUser($user)->allows($ability, $monitoringIncident),
    ));
}

it('is the policy of the incidents', function (): void {
    expect(Gate::getPolicyFor(MonitoringIncident::class))->toBeInstanceOf(MonitoringIncidentPolicy::class);
});

it('lets a reader see the incidents and an operator also take, resolve and add notes to them', function (array $adminRoles, array $expectedAbilities): void {
    /** @var list<AdminRole> $adminRoles */
    expect(allowedIncidentAbilities(['viewAny', 'view', 'acknowledge', 'resolve', 'addNote'], ...$adminRoles))->toBe($expectedAbilities);
})->with([
    'reader' => [[AdminRole::Admin, AdminRole::AdminMonitoringReader], ['viewAny', 'view']],
    'operator' => [[AdminRole::Admin, AdminRole::AdminMonitoringOperator], ['viewAny', 'view', 'acknowledge', 'resolve', 'addNote']],
    'another section' => [[AdminRole::Admin, AdminRole::AdminUsersReader], []],
]);

it('denies every change of the record even to an operator', function (): void {
    $abilities = ['create', 'update', 'delete', 'deleteAny', 'restore', 'restoreAny', 'forceDelete', 'forceDeleteAny', 'replicate', 'reorder'];

    expect(allowedIncidentAbilities($abilities, AdminRole::Admin, AdminRole::AdminMonitoringOperator))
        ->toBeEmpty()
        ->and(array_filter($abilities, static fn (string $ability): bool => ! method_exists(MonitoringIncidentPolicy::class, $ability)))
        ->toBeEmpty();
});
