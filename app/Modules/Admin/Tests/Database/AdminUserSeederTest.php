<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Database\Seeders\AdminUserSeeder;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Models\Role;
use App\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

it('assigns Angel backup operations, user moderation, role management and all reader roles while preserving existing assignments', function (string $environment): void {
    $this->app->detectEnvironment(fn (): string => $environment);

    $user = createUser();
    $user->forceFill(['email' => 'angel@gmail.com'])->save();

    $this->seed(AdminAuthorizationSeeder::class);

    $customAdminRole = Role::query()->create([
        'name' => 'admin-auditor',
        'guard_name' => 'admin',
    ]);

    $user->assignRole($customAdminRole);

    $this->seed(AdminUserSeeder::class);
    $this->seed(AdminUserSeeder::class);

    $user->refresh();

    $expectedPermissionNames = [
        AdminPermission::AdminAccess->value,
        AdminPermission::AdminDashboardView->value,
        AdminPermission::AdminPostsView->value,
        AdminPermission::AdminPostsViewAny->value,
        AdminPermission::AdminUsersView->value,
        AdminPermission::AdminUsersViewAny->value,
        AdminPermission::AdminActivityViewAny->value,
        AdminPermission::AdminActivityView->value,
        AdminPermission::AdminBackupsView->value,
        AdminPermission::AdminBackupsCreate->value,
        AdminPermission::AdminBackupsDownload->value,
        AdminPermission::AdminMonitoringView->value,
        AdminPermission::AdminMonitoringRunChecks->value,
        AdminPermission::AdminUsersSuspend->value,
        AdminPermission::AdminUsersReactivate->value,
        AdminPermission::AdminUsersFriendships->value,
        AdminPermission::AdminAnnouncementsViewAny->value,
        AdminPermission::AdminAnnouncementsView->value,
        AdminPermission::AdminAnnouncementsReview->value,
        AdminPermission::AdminAnnouncementsCreate->value,
        AdminPermission::AdminAnnouncementsUpdate->value,
        AdminPermission::AdminAnnouncementsDelete->value,
        AdminPermission::AdminRolesViewAny->value,
        AdminPermission::AdminRolesView->value,
        AdminPermission::AdminRolesUpdate->value,
        AdminPermission::AdminRolesCreate->value,
        AdminPermission::AdminRolesDelete->value,
        AdminPermission::AdminUsersRoles->value,
    ];

    $expectedRoleNames = [
        AdminRole::Admin->value,
        AdminRole::AdminDashboardReader->value,
        AdminRole::AdminUsersReader->value,
        AdminRole::AdminPostsReader->value,
        AdminRole::AdminActivityReader->value,
        AdminRole::AdminBackupsReader->value,
        AdminRole::AdminBackupsOperator->value,
        AdminRole::AdminMonitoringOperator->value,
        AdminRole::AdminUsersModerator->value,
        AdminRole::AdminAnnouncementsManager->value,
        AdminRole::AdminAnnouncementsReviewer->value,
        AdminRole::AdminRolesManager->value,
        $customAdminRole->name,
    ];

    expect($user->getRoleNames()->sort()->values()->all())
        ->toBe(collect($expectedRoleNames)->sort()->values()->all())
        ->and($user->getAllPermissions()->pluck('name')->sort()->values()->all())
        ->toBe(collect($expectedPermissionNames)->sort()->values()->all());
})->with([
    'local' => 'local',
    'testing' => 'testing',
]);

it('preserves the roles that other users already have', function (): void {
    $user = createUser();
    $user->forceFill(['email' => 'angel@gmail.com'])->save();
    $limitedAdmin = createUser();
    $reader = createUser();

    /** @var Factory<User> $userFactory */
    $userFactory = User::factory();

    $userFactory->count(28)->create();

    $this->seed(AdminAuthorizationSeeder::class);

    $limitedAdmin->assignRole(AdminRole::Admin->value, AdminRole::AdminUsersReader->value);
    $reader->assignRole(AdminRole::AdminUsersReader->value);

    $this->seed(AdminUserSeeder::class);

    expect($limitedAdmin->refresh()->hasAllRoles([
        AdminRole::Admin->value,
        AdminRole::AdminUsersReader->value,
    ]))->toBeTrue()
        ->and($reader->refresh()->hasRole(AdminRole::AdminUsersReader->value))->toBeTrue();
});

it('never gives the role management roles to random administrators', function (): void {
    $user = createUser();
    $user->forceFill(['email' => 'angel@gmail.com'])->save();

    /** @var Factory<User> $userFactory */
    $userFactory = User::factory();

    $userFactory->count(29)->create();

    $this->seed(AdminAuthorizationSeeder::class);
    $this->seed(AdminUserSeeder::class);

    $roleManagers = User::query()
        ->role([AdminRole::AdminRolesManager->value, AdminRole::AdminRolesReader->value], 'admin')
        ->pluck('email')
        ->all();

    expect(User::query()->role(AdminRole::Admin->value, 'admin')->count())->toBeGreaterThan(1)
        ->and($roleManagers)->toBe(['angel@gmail.com']);
});

it('does not assign the reviewer role outside local and testing environments', function (): void {
    $user = createUser();
    $user->forceFill(['email' => 'angel@gmail.com'])->save();

    $this->seed(AdminAuthorizationSeeder::class);
    $this->app->detectEnvironment(fn (): string => 'production');

    resolve(AdminUserSeeder::class)->run();

    expect($user->refresh()->hasRole(AdminRole::AdminAnnouncementsReviewer->value, 'admin'))->toBeFalse();
});
